<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Chat de soporte del lado del cliente (web y app de iPhone). */
class SupportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        // Al abrir el chat, las respuestas del administrador quedan como leídas.
        SupportMessage::where('user_id', $userId)
            ->where('sender', 'admin')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $messages = SupportMessage::with('admin')
            ->where('user_id', $userId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (SupportMessage $m) => $m->toChatArray());

        return response()->json(['messages' => $messages]);
    }

    public function unread(Request $request): JsonResponse
    {
        $count = SupportMessage::where('user_id', $request->user()->id)
            ->where('sender', 'admin')
            ->whereNull('read_at')
            ->count();

        return response()->json(['unread' => $count]);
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

        $message = SupportMessage::create([
            'user_id' => $request->user()->id,
            'sender' => 'user',
            'body' => $body,
        ]);

        return response()->json(['message' => $message->toChatArray()], 201);
    }
}
