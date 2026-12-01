<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\FormatsAuthUser;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Foto de perfil del usuario. La sube la app del iPhone; la web y el reloj la muestran.
 * El usuario solo trae `photo_updated_at` (la imagen se pide aparte para no hacer pesado /auth/me).
 */
class ProfilePhotoController extends Controller
{
    use FormatsAuthUser;

    /** ~600 KB de imagen (en base64 ocupa un tercio más). */
    private const MAX_BASE64_LENGTH = 820_000;

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'photo' => $user->profile_photo ? 'data:image/jpeg;base64,'.$user->profile_photo : null,
            'updated_at' => $user->profile_photo_updated_at?->toIso8601String(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'photo' => ['required', 'string', 'max:'.self::MAX_BASE64_LENGTH],
        ]);

        // Acepta "data:image/jpeg;base64,..." o solo el base64.
        $base64 = preg_replace('#^data:image/[a-z]+;base64,#i', '', trim($validated['photo']));
        $bytes = base64_decode($base64, true);
        $isJpeg = $bytes !== false && str_starts_with($bytes, "\xFF\xD8\xFF");
        $isPng = $bytes !== false && str_starts_with($bytes, "\x89PNG");
        if (! $isJpeg && ! $isPng) {
            return response()->json(['message' => 'La foto debe ser una imagen JPEG o PNG.'], 422);
        }

        $user = $request->user();
        $user->profile_photo = base64_encode($bytes);
        $user->profile_photo_updated_at = now();
        $user->save();

        return response()->json(['message' => 'Foto de perfil actualizada.', 'user' => $this->formatUser($user)]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->profile_photo = null;
        $user->profile_photo_updated_at = null;
        $user->save();

        return response()->json(['message' => 'Foto de perfil eliminada.', 'user' => $this->formatUser($user)]);
    }
}
