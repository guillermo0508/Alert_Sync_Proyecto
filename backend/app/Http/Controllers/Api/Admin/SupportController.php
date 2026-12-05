<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Bandeja de soporte del administrador: una conversación por cliente. */
class SupportController extends Controller
{
    public function conversations(): JsonResponse
    {
        $userIds = SupportMessage::query()
            ->select('user_id')
            ->distinct()
            ->pluck('user_id');

        $users = User::whereIn('id', $userIds)->get()->keyBy('id');

        $conversations = $userIds->map(function ($userId) use ($users) {
            $user = $users->get($userId);
            if (! $user) {
                return null;
            }

            $last = SupportMessage::where('user_id', $userId)
                ->where('sender', '!=', 'system')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();

            return [
                'user' => $this->formatUser($user),
                'last_message' => $last?->body,
                'last_sender' => $last?->sender,
                'last_at' => $last?->created_at?->toIso8601String(),
                'state' => SupportTicket::latestFor($userId)?->state() ?? 'open',
                'unread' => SupportMessage::where('user_id', $userId)
                    ->where('sender', 'user')
                    ->whereNull('read_at')
                    ->count(),
            ];
        })->filter()->sortByDesc('last_at')->values();

        return response()->json(['conversations' => $conversations]);
    }

    public function unread(): JsonResponse
    {
        return response()->json([
            'unread' => SupportMessage::where('sender', 'user')->whereNull('read_at')->count(),
        ]);
    }

    public function show(Request $request, string $userId): JsonResponse
    {
        $after = (int) $request->query('after', 0);
        $user = User::findOrFail($userId);

        SupportMessage::where('user_id', $user->id)
            ->where('sender', 'user')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $messages = SupportMessage::with('admin')
            ->where('user_id', $user->id)
            ->when($after > 0, fn ($q) => $q->where('id', '>', $after))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (SupportMessage $m) => $m->toChatArray());

        return response()->json([
            'user' => $this->formatUser($user),
            'messages' => $messages,
            'read_up_to' => (string) (SupportMessage::where('user_id', $user->id)
                ->where('sender', 'admin')->whereNotNull('read_at')->max('id') ?? ''),
            'ticket' => SupportTicket::with('closer')->where('user_id', $user->id)->latest('id')->first()?->toChatArray(),
        ]);
    }

    public function reply(Request $request, string $userId): JsonResponse
    {
        $user = User::findOrFail($userId);

        if ($user->isAdmin()) {
            return response()->json(['message' => 'Solo puedes responder a clientes.'], 422);
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $body = trim($validated['body']);
        if ($body === '') {
            return response()->json(['message' => 'El mensaje no puede estar vacío.'], 422);
        }

        // Responder a un chat finalizado lo vuelve a abrir como un chat nuevo.
        $ticket = SupportTicket::openFor($user->id);

        $message = SupportMessage::create([
            'user_id' => $user->id,
            'ticket_id' => $ticket->id,
            'sender' => 'admin',
            'admin_id' => $request->user()->id,
            'body' => $body,
        ]);
        $message->load('admin');

        return response()->json([
            'message' => $message->toChatArray(),
            'ticket' => $ticket->toChatArray(),
        ], 201);
    }

    /** Finaliza el chat abierto del cliente indicando si se resolvió o no. */
    public function close(Request $request, string $userId): JsonResponse
    {
        $user = User::findOrFail($userId);

        $validated = $request->validate([
            'resolved' => ['required', 'boolean'],
        ]);

        $ticket = SupportTicket::where('user_id', $user->id)->where('status', 'open')->latest('id')->first();
        if (! $ticket) {
            return response()->json(['message' => 'Este chat ya está finalizado.'], 422);
        }

        $resolved = (bool) $validated['resolved'];
        $admin = $request->user();

        $ticket->update([
            'status' => 'closed',
            'resolved' => $resolved,
            'closed_by' => $admin->id,
            'closed_at' => now(),
        ]);

        // Al finalizar, lo que escribió el cliente queda atendido (ya no cuenta como sin leer).
        SupportMessage::where('user_id', $user->id)
            ->where('sender', 'user')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        // Aviso en el hilo para el cliente y el administrador.
        $notice = SupportMessage::create([
            'user_id' => $user->id,
            'ticket_id' => $ticket->id,
            'sender' => 'system',
            'admin_id' => $admin->id,
            'body' => $resolved
                ? "{$admin->name} finalizó el chat · ✅ Problema resuelto"
                : "{$admin->name} finalizó el chat · ❌ Problema no resuelto",
            'read_at' => now(),
        ]);
        $notice->load('admin');
        $ticket->load('closer');

        return response()->json([
            'message' => $notice->toChatArray(),
            'ticket' => $ticket->toChatArray(),
        ]);
    }

    private function formatUser(User $user): array
    {
        return [
            'id' => (string) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'plan' => $user->plan ?? 'Demo',
        ];
    }
}
