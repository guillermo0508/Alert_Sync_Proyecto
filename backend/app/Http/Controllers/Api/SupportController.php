<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Chat de soporte del lado del cliente (web y app de iPhone). */
class SupportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        // El cliente solo ve su chat actual: los chats finalizados quedan cerrados y,
        // si tiene otra duda, inicia uno nuevo (vacío).
        $ticket = SupportTicket::with('closer')->where('user_id', $userId)->latest('id')->first();

        // Al abrir el chat, las respuestas del administrador quedan como leídas.
        SupportMessage::where('user_id', $userId)
            ->where('sender', 'admin')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        // Con ?after=<id> solo se devuelven los mensajes nuevos: el chat consulta cada
        // segundo y así cada consulta es muy ligera.
        $after = (int) $request->query('after', 0);

        $messages = SupportMessage::with('admin')
            ->where('user_id', $userId)
            ->when($ticket, fn ($q) => $q->where('ticket_id', $ticket->id))
            ->when($after > 0, fn ($q) => $q->where('id', '>', $after))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (SupportMessage $m) => $m->toChatArray());

        return response()->json([
            'messages' => $messages,
            // Último mensaje propio que la otra parte ya leyó (para mostrar "Visto").
            'read_up_to' => (string) (SupportMessage::where('user_id', $userId)
                ->where('sender', 'user')->whereNotNull('read_at')->max('id') ?? ''),
            'ticket' => $ticket?->toChatArray(),
        ]);
    }

    /** Inicia un chat nuevo después de que el administrador finalizó el anterior. */
    public function startNew(Request $request): JsonResponse
    {
        $ticket = SupportTicket::openFor($request->user()->id);

        return response()->json(['ticket' => $ticket->toChatArray(), 'messages' => []], 201);
    }

    public function unread(Request $request): JsonResponse
    {
        $count = SupportMessage::where('user_id', $request->user()->id)
            ->where('sender', 'admin')
            ->whereNull('read_at')
            ->count();

        return response()->json(['unread' => $count]);
    }

    /**
     * Mensajes nuevos del administrador para avisar con una notificación en el iPhone
     * cuando el cliente no tiene el chat abierto. No los marca como leídos.
     */
    public function inbox(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $after = (int) $request->query('after', 0);

        $messages = SupportMessage::with('admin')
            ->where('user_id', $userId)
            ->whereIn('sender', ['admin', 'system'])
            ->where('id', '>', $after)
            ->orderBy('id')
            ->limit(20)
            ->get()
            ->map(fn (SupportMessage $m) => $m->toChatArray());

        return response()->json([
            'messages' => $messages,
            'last_id' => (string) (SupportMessage::where('user_id', $userId)->max('id') ?? 0),
            'unread' => SupportMessage::where('user_id', $userId)->where('sender', 'admin')->whereNull('read_at')->count(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $body = trim($validated['body']);
        if ($body === '') {
            return response()->json(['message' => 'El mensaje no puede estar vacío.'], 422);
        }

        // Un chat finalizado ya no acepta mensajes: hay que iniciar uno nuevo.
        $latest = SupportTicket::latestFor($request->user()->id);
        if ($latest && $latest->status !== 'open') {
            return response()->json([
                'message' => 'Este chat fue finalizado por soporte. Inicia un chat nuevo si tienes otra duda.',
                'ticket' => $latest->toChatArray(),
            ], 409);
        }
        $ticket = $latest ?? SupportTicket::openFor($request->user()->id);

        $message = SupportMessage::create([
            'user_id' => $request->user()->id,
            'ticket_id' => $ticket->id,
            'sender' => 'user',
            'body' => $body,
        ]);

        return response()->json([
            'message' => $message->toChatArray(),
            'ticket' => $ticket->toChatArray(),
        ], 201);
    }
}
