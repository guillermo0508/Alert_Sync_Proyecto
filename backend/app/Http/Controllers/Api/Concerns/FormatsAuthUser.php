<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\User;

trait FormatsAuthUser
{
    protected function formatUser(User $user): array
    {
        $planExpiresAt = $user->plan_expires_at?->toIso8601String();

        return [
            'id' => (string) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'username' => $user->username ?? null,
            'phone' => $user->phone,
            'blood_type' => $user->blood_type,
            'allergies' => $user->allergies,
            'plan' => $user->plan ?? 'Demo',
            'plan_expires_at' => $planExpiresAt,
            'planExpiresAt' => $planExpiresAt,
            'fechaCorte' => $planExpiresAt,
            'next_plan' => $user->next_plan,
            'devices' => $user->devices ?? ['watch' => false, 'alexa' => false],
            'device_names' => $user->device_names ?? ['watch' => null, 'alexa' => null],
            'role' => $user->role ?? 'user',
            'terms_accepted' => $user->terms_accepted_at !== null,
            // La imagen se pide en GET /auth/photo; aquí solo cuándo cambió (para no hacer pesado /auth/me).
            'photo_updated_at' => $user->profile_photo_updated_at?->toIso8601String(),
            'payment_method' => [
                'has_card' => ! empty($user->payment_card_last_four),
                'card_last_four' => $user->payment_card_last_four,
                'card_name' => $user->payment_card_name,
                'card_expiry' => $user->payment_card_expiry,
                'auto_renew' => (bool) ($user->auto_renew ?? false),
            ],
        ];
    }
}
