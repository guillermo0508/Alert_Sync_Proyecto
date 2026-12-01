<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Términos y Aviso de privacidad: se aceptan una sola vez y quedan guardados en la cuenta. */
class TermsAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_terms_are_saved_once_and_reported_by_check_email(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com', 'password' => 'Secreta123!', 'status' => 'active']);

        $this->postJson('/api/auth/check-email', ['email' => 'ana@example.com'])
            ->assertOk()->assertJsonPath('terms_accepted', false);

        $this->postJson('/api/auth/login', ['email' => 'ana@example.com', 'password' => 'Secreta123!', 'accept_terms' => true])
            ->assertOk()->assertJsonPath('user.terms_accepted', true);
        $acceptedAt = $user->fresh()->terms_accepted_at;
        $this->assertNotNull($acceptedAt);

        $this->postJson('/api/auth/check-email', ['email' => 'ana@example.com'])
            ->assertOk()->assertJsonPath('terms_accepted', true);

        // Entrar de nuevo no cambia la fecha original de aceptación.
        $this->travel(1)->days();
        $this->postJson('/api/auth/login', ['email' => 'ana@example.com', 'password' => 'Secreta123!', 'accept_terms' => true])
            ->assertOk();
        $this->assertTrue($acceptedAt->equalTo($user->fresh()->terms_accepted_at));
    }

    public function test_login_without_accepting_still_works_for_the_apps(): void
    {
        User::factory()->create(['email' => 'luis@example.com', 'password' => 'Secreta123!', 'status' => 'active']);

        $this->postJson('/api/auth/login', ['email' => 'luis@example.com', 'password' => 'Secreta123!'])
            ->assertOk()->assertJsonPath('user.terms_accepted', false);
    }
}
