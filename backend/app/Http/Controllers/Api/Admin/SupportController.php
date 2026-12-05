<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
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
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();

            return [
                'user' => [
                    'id' => (string) $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'plan' => $user->plan ?? 'Demo',
                ],
                'last_message' => $last?->body,
                'last_sender' => $last?->sender,
                'last_at' => $last?->created_at?->toIso8601String(),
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

    public function show(string $userId): JsonResponse
    {
        $user = User::findOrFail($userId);

        SupportMessage::where('user_id', $user->id)
            ->where('sender', 'user')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $messages = SupportMessage::with('admin')
            ->where('user_id', $user->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (SupportMessage $m) => $m->toChatArray());

        return response()->json([
            'user' => [
                'id' => (string) $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'plan' => $user->plan ?? 'Demo',
            ],
            'messages' => $messages,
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

        $message = SupportMessage::create([
            'user_id' => $user->id,
            'sender' => 'admin',
            'admin_id' => $request->user()->id,
            'body' => $body,
        ]);
        $message->load('admin');

        return response()->json(['message' => $message->toChatArray()], 201);
    }
}
