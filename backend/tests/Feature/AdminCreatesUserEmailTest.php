<?php

namespace Tests\Feature;

use App\Mail\AdminUserRegistered;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Al crear un cliente desde el panel admin se le envía el correo para activar su cuenta. */
class AdminCreatesUserEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_client_receives_welcome_email(): void
    {
        Mail::fake();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'username' => 'admin_test']));

        $this->postJson('/api/admin/users', [
            'name' => 'Cliente Nuevo',
            'email' => 'cliente.nuevo@example.com',
            'plan' => 'Básico',
            'role' => 'user',
        ])->assertCreated();

        Mail::assertSent(AdminUserRegistered::class, function (AdminUserRegistered $mail) {
            $html = $mail->render();

            return $mail->hasTo('cliente.nuevo@example.com') && str_contains($html, 'Cliente Nuevo');
        });
    }

    public function test_admin_sees_when_the_email_could_not_be_sent_and_can_resend_it(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'username' => 'admin_test']));
        config(['mail.default' => 'failing']);
        config(['mail.mailers.failing' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]]);

        $response = $this->postJson('/api/admin/users', [
            'name' => 'Cliente Nuevo',
            'email' => 'cliente.nuevo@example.com',
            'role' => 'user',
        ])->assertCreated()
            ->assertJsonPath('mail_sent', false);
        $this->assertNotEmpty($response->json('mail_error'));

        $id = $response->json('user.id');
        $this->postJson("/api/admin/users/{$id}/resend-welcome")->assertStatus(502)->assertJsonPath('mail_sent', false);

        config(['mail.default' => 'array']);
        $this->postJson("/api/admin/users/{$id}/resend-welcome")->assertOk()->assertJsonPath('mail_sent', true);

        User::whereKey($id)->update(['status' => 'active']);
        $this->postJson("/api/admin/users/{$id}/resend-welcome")->assertStatus(422);
    }
}
