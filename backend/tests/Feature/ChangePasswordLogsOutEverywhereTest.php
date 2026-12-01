<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cambiar la contraseña cierra la sesión en todos los dispositivos (web, iPhone y reloj). */
class ChangePasswordLogsOutEverywhereTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_password_revokes_every_session(): void
    {
        $user = User::factory()->create(['password' => 'Vieja123!', 'status' => 'active']);
        $web = $user->createToken('alertsync-web')->plainTextToken;
        $phone = $user->createToken('alertsync-web')->plainTextToken;
        $watch = $user->createToken('alertsync-watch')->plainTextToken;

        $this->withToken($phone)->postJson('/api/auth/change-password', [
            'current_password' => 'Vieja123!',
            'password' => 'Nueva456!',
            'password_confirmation' => 'Nueva456!',
        ])->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        foreach ([$web, $phone, $watch] as $token) {
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
        }
    }
}
