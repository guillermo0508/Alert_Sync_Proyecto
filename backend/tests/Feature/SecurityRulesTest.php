<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Correcciones de las pruebas de caja blanca y caja negra (INC-001 y INC-002). */
class SecurityRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_blocked_after_five_failed_attempts(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'mala'])->assertStatus(422);
        }
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'mala'])
            ->assertStatus(429)
            ->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Demasiados intentos.'));
    }

    public function test_login_limit_is_per_email_so_other_users_can_still_log_in(): void
    {
        $blocked = User::factory()->create();
        $other = User::factory()->create();
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/auth/login', ['email' => $blocked->email, 'password' => 'mala']);
        }
        $this->postJson('/api/auth/login', ['email' => $other->email, 'password' => 'password'])->assertOk();
    }

    public function test_demo_account_cannot_send_sos(): void
    {
        Sanctum::actingAs(User::factory()->create(['plan' => 'Demo']));
        $this->postJson('/api/alerts/sos', ['source' => 'mobile'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Función bloqueada. Se requiere plan activo.');
        $this->assertDatabaseCount('alerts', 0);
    }

    public function test_paid_plans_can_send_sos(): void
    {
        Mail::fake();
        foreach (['Básico', 'Premium'] as $plan) {
            $user = User::factory()->create(['plan' => $plan]);
            Contact::create(['user_id' => $user->id, 'name' => 'Mamá', 'email' => 'mama@example.com', 'verified' => true, 'priority' => 1]);
            Sanctum::actingAs($user);
            $this->postJson('/api/alerts/sos', ['source' => 'mobile'])->assertCreated()->assertJsonPath('notified_count', 1);
        }
    }

    public function test_validation_messages_are_in_spanish(): void
    {
        Sanctum::actingAs(User::factory()->create(['plan' => 'Premium']));
        $this->postJson('/api/contacts', ['name' => '', 'email' => 'no-es-correo'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'El nombre es obligatorio. (y 1 error más)')
            ->assertJsonPath('errors.name.0', 'El nombre es obligatorio.')
            ->assertJsonPath('errors.email.0', 'El correo electrónico debe ser un correo electrónico válido.');
    }
}
