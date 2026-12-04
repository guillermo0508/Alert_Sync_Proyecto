<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\SosAlert;
use App\Mail\SosCancelled;
use App\Models\Alert;
use App\Models\Contact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AlertController extends Controller
{
    /** Zona horaria con la que se muestran las fechas en los correos. */
    private const MAIL_TIMEZONE = 'America/Mexico_City';

    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $alerts = Alert::where('user_id', $userId)
            ->whereNull('user_deleted_at')
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get()
            ->makeHidden('user_deleted_at');

        return response()->json([
            'alerts' => $alerts,
            // Permite a las apps mostrar "Recuperar borradas" solo cuando hay algo que recuperar.
            'deleted_count' => Alert::where('user_id', $userId)->whereNotNull('user_deleted_at')->count(),
        ]);
    }

    /** Borra una alerta del historial del usuario (en la web, el celular y el reloj). */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $alert = Alert::where('user_id', $request->user()->id)->whereNull('user_deleted_at')->find($id);
        if (! $alert) {
            return response()->json(['message' => 'Alerta no encontrada.'], 404);
        }
        $alert->update(['user_deleted_at' => now()]);

        return response()->json(['message' => 'Alerta borrada del historial.', 'deleted' => 1]);
    }

    /**
     * Borra varias alertas (`ids`) o, si no se envían, todo el historial del usuario.
     */
    public function clear(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['sometimes', 'array', 'max:500'],
            'ids.*' => ['integer'],
        ]);

        $query = Alert::where('user_id', $request->user()->id)->whereNull('user_deleted_at');
        if (array_key_exists('ids', $data)) {
            $query->whereIn('id', $data['ids']);
        }
        $deleted = $query->update(['user_deleted_at' => now()]);

        return response()->json(['message' => 'Historial actualizado.', 'deleted' => $deleted]);
    }

    /** Recupera todas las alertas que el usuario había borrado de su historial. */
    public function restore(Request $request): JsonResponse
    {
        $restored = Alert::where('user_id', $request->user()->id)
            ->whereNotNull('user_deleted_at')
            ->update(['user_deleted_at' => null]);

        return response()->json(['message' => 'Alertas recuperadas.', 'restored' => $restored]);
    }

    public function trigger(Request $request): JsonResponse
    {
        if (! $request->filled('source')) {
            $request->merge(['source' => 'watch']);
        }

        $validated = $request->validate([
            'source' => ['required', 'in:watch,alexa,dashboard,dashboard-premium,mobile,web,simulator'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        // El Modo Demo no envía alertas reales: la regla se valida aquí también, no solo en las apps.
        if (! in_array($user->plan, ['Básico', 'Premium'], true)) {
            return response()->json([
                'message' => 'Función bloqueada. Se requiere plan activo.',
            ], 403);
        }

        // Solo reciben la alerta los contactos que aceptaron la invitación por correo
        // (los pendientes y rechazados no), sin importar si el SOS sale del celular,
        // del reloj o de la web.
        $contacts = Contact::where('user_id', $user->id)->where('verified', true)->orderBy('priority')->get();

        $notified = $contacts->map(fn (Contact $contact) => [
            'id' => (string) $contact->id,
            'name' => $contact->name,
            'phone' => $contact->phone,
            'email' => $contact->email,
            // Solo correo (no hay proveedor de SMS).
            'channels' => $contact->email ? ['email'] : [],
        ])->all();

        $alert = Alert::create([
            'user_id' => $user->id,
            'source' => $validated['source'],
            'status' => 'sent',
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'message' => $validated['message'] ?? 'Alerta SOS activada — se requiere ayuda inmediata.',
            'contacts_notified' => $notified,
            'metadata' => [
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ],
        ]);

        $emailCount = count(array_filter($notified, fn ($c) => $this->wantsEmail($c)));

        // Los correos se envían después de responder, para que la app no espere al servidor SMTP.
        $ownerName = $user->name ?: 'Un usuario de ALERT SYNC';
        $ownerPhone = $user->phone ?: null;
        $medical = ['blood_type' => $user->blood_type ?: null, 'allergies' => $user->allergies ?: null];
        dispatch(function () use ($alert, $notified, $ownerName, $ownerPhone, $medical) {
            $this->sendSosEmails($alert, $notified, $ownerName, $ownerPhone, $medical);
        })->afterResponse();

        $count = $contacts->count();

        return response()->json([
            // El reloj y el celular muestran este texto tal cual.
            'message' => $count === 0
                ? 'Alerta registrada, pero no tienes contactos confirmados: nadie recibió el aviso.'
                : "Alerta SOS enviada a {$count} contacto(s) confirmado(s).",
            'notified_count' => $count,
            'alert' => $alert,
            'contacts_count' => count($notified),
            'emails_count' => $emailCount,
        ], 201);
    }

    /**
     * Audio grabado por el celular al activar el SOS: se guarda en la alerta y se envía adjunto
     * a los contactos que recibieron la alerta por correo.
     */
    public function uploadAudio(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'audio' => ['required', 'string', 'max:3000000'], // ~2.2 MB de audio
            'mime' => ['nullable', 'string', 'max:40'],
            'duration' => ['nullable', 'integer', 'between:1,600'],
        ]);

        $user = $request->user();
        $alert = Alert::where('user_id', $user->id)->whereKey($id)->first();
        if (! $alert) {
            return response()->json(['message' => 'Alerta no encontrada.'], 404);
        }

        $bytes = base64_decode(preg_replace('#^data:[^;]+;base64,#', '', $validated['audio']), true);
        if ($bytes === false || strlen($bytes) < 100) {
            return response()->json(['message' => 'El audio no es válido.'], 422);
        }

        $alert->audio = base64_encode($bytes);
        $alert->audio_mime = $validated['mime'] ?? 'audio/mp4';
        $alert->audio_duration = $validated['duration'] ?? null;
        $alert->audio_uploaded_at = now();
        $alert->save();

        // Si la alerta ya se canceló, no se manda el audio.
        if ($alert->status === 'cancelled') {
            return response()->json(['message' => 'La alerta ya se canceló: el audio no se envió.', 'alert' => $alert->fresh()]);
        }

        // Se envía antes de responder, para que la app muestre el resultado real (antes decía
        // "enviado" aunque el correo fallara después).
        $ownerName = $user->name ?: 'Un usuario de ALERT SYNC';
        [$sent, $failed, $lastError] = $this->sendAudioEmails($alert, $alert->contacts_notified ?? [], $ownerName, $bytes);

        $metadata = $alert->metadata ?? [];
        $metadata['audio_emails'] = ['sent' => $sent, 'failed' => $failed, 'error' => $lastError, 'at' => now()->toIso8601String()];
        $alert->metadata = $metadata;
        $alert->save();

        if ($sent === 0 && $failed > 0) {
            return response()->json([
                'message' => 'El audio se guardó, pero no se pudo enviar por correo. Intenta más tarde.',
                'error' => $lastError,
                'alert' => $alert->fresh(),
            ], 502);
        }

        return response()->json([
            'message' => match (true) {
                $sent === 0 => 'Audio guardado en la alerta (ningún contacto recibe correo).',
                $failed > 0 => "Audio enviado a {$sent} contacto(s); a {$failed} no se pudo enviar.",
                default => "Audio enviado a {$sent} contacto(s).",
            },
            'emails_sent' => $sent,
            'emails_failed' => $failed,
            'alert' => $alert->fresh(),
        ]);
    }

    /** Descarga el audio de una alerta (para escucharlo en la web o la app). */
    public function audio(Request $request, string $id): JsonResponse
    {
        $alert = Alert::where('user_id', $request->user()->id)->whereKey($id)->first();
        if (! $alert || ! $alert->audio) {
            return response()->json(['message' => 'Esta alerta no tiene audio.'], 404);
        }

        return response()->json([
            'audio' => 'data:'.($alert->audio_mime ?: 'audio/mp4').';base64,'.$alert->audio,
            'duration' => $alert->audio_duration,
        ]);
    }

    /**
     * Cancela una alerta enviada y avisa por correo a los contactos que la recibieron.
     */
    public function cancel(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $alert = Alert::where('user_id', $user->id)->whereKey($id)->first();

        if (! $alert) {
            return response()->json(['message' => 'Alerta no encontrada.'], 404);
        }

        if ($alert->status === 'cancelled') {
            return response()->json(['message' => 'La alerta ya estaba cancelada.', 'alert' => $alert]);
        }

        $metadata = $alert->metadata ?? [];
        $metadata['cancelled_at'] = now()->toIso8601String();
        $alert->status = 'cancelled';
        $alert->metadata = $metadata;
        $alert->save();

        $ownerName = $user->name ?: 'Un usuario de ALERT SYNC';
        $notified = $alert->contacts_notified ?? [];
        dispatch(function () use ($alert, $notified, $ownerName) {
            $this->sendCancellationEmails($alert, $notified, $ownerName);
        })->afterResponse();

        return response()->json([
            'message' => 'Alerta cancelada. Se avisó a tus contactos.',
            'alert' => $alert,
        ]);
    }

    // ---------------------------------------------------------------------
    // Envío de correos
    // ---------------------------------------------------------------------

    private function wantsEmail(array $contact): bool
    {
        return ! empty($contact['email']) && in_array('email', $contact['channels'] ?? [], true);
    }

    private function formatDate(?Carbon $date): string
    {
        return ($date ?? now())->copy()->timezone(self::MAIL_TIMEZONE)->format('d/m/Y h:i A');
    }

    private function sendSosEmails(Alert $alert, array $notified, string $ownerName, ?string $ownerPhone, array $medical = []): void
    {
        $mapsUrl = ($alert->latitude !== null && $alert->longitude !== null)
            ? "https://www.google.com/maps/search/?api=1&query={$alert->latitude},{$alert->longitude}"
            : null;
        $sentAt = $this->formatDate($alert->created_at);

        foreach ($notified as $contact) {
            if (! $this->wantsEmail($contact)) {
                continue;
            }
            try {
                Mail::to($contact['email'])->send(new SosAlert(
                    contactName: $contact['name'] ?? 'contacto',
                    ownerName: $ownerName,
                    alertMessage: $alert->message,
                    sentAt: $sentAt,
                    mapsUrl: $mapsUrl,
                    ownerPhone: $ownerPhone,
                    bloodType: $medical['blood_type'] ?? null,
                    allergies: $medical['allergies'] ?? null,
                ));
            } catch (\Throwable $e) {
                Log::error("Error enviando correo SOS (alerta {$alert->id}) a {$contact['email']}: " . $e->getMessage());
            }
        }
    }

    /** @return array{0:int,1:int,2:?string} [enviados, fallidos, último error] */
    private function sendAudioEmails(Alert $alert, array $notified, string $ownerName, string $bytes): array
    {
        $sentAt = $this->formatDate($alert->created_at);
        $sent = 0;
        $failed = 0;
        $lastError = null;
        foreach ($notified as $contact) {
            if (! $this->wantsEmail($contact)) {
                continue;
            }
            try {
                Mail::to($contact['email'])->send(new \App\Mail\SosAudio(
                    contactName: $contact['name'] ?? 'contacto',
                    ownerName: $ownerName,
                    sentAt: $sentAt,
                    durationSeconds: (int) ($alert->audio_duration ?? 0),
                    audioBytes: $bytes,
                    mime: $alert->audio_mime ?: 'audio/mp4',
                ));
                $sent++;
            } catch (\Throwable $e) {
                $failed++;
                $lastError = $e->getMessage();
                Log::error("Error enviando audio SOS (alerta {$alert->id}) a {$contact['email']}: " . $e->getMessage());
            }
        }

        return [$sent, $failed, $lastError];
    }

    private function sendCancellationEmails(Alert $alert, array $notified, string $ownerName): void
    {
        $sentAt = $this->formatDate($alert->created_at);
        $cancelledAt = $this->formatDate(now());

        foreach ($notified as $contact) {
            if (! $this->wantsEmail($contact)) {
                continue;
            }
            try {
                Mail::to($contact['email'])->send(new SosCancelled(
                    contactName: $contact['name'] ?? 'contacto',
                    ownerName: $ownerName,
                    sentAt: $sentAt,
                    cancelledAt: $cancelledAt,
                ));
            } catch (\Throwable $e) {
                Log::error("Error enviando correo de cancelación (alerta {$alert->id}) a {$contact['email']}: " . $e->getMessage());
            }
        }
    }
}
