<?php

namespace Tests\Feature;

use App\Models\SupportMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Chat de soporte cliente ↔ administrador y administradores sin plan. */
class SupportChatAndAdminUsersTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'username' => 'admin_test']);
    }

    public function test_client_and_admin_can_chat(): void
    {
        $client = User::factory()->create();
        $admin = $this->admin();

        Sanctum::actingAs($client);
        $this->postJson('/api/support/messages', ['body' => 'Hola, necesito ayuda'])
            ->assertCreated()
            ->assertJsonPath('message.sender', 'user');

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/support/unread')->assertJsonPath('unread', 1);
        $this->getJson('/api/admin/support/conversations')
            ->assertOk()
            ->assertJsonPath('conversations.0.user.id', (string) $client->id)
            ->assertJsonPath('conversations.0.unread', 1);

        $this->getJson("/api/admin/support/conversations/{$client->id}")
            ->assertOk()
            ->assertJsonCount(1, 'messages');
        $this->getJson('/api/admin/support/unread')->assertJsonPath('unread', 0);

        $this->postJson("/api/admin/support/conversations/{$client->id}", ['body' => 'Claro, ¿en qué te ayudo?'])
            ->assertCreated()
            ->assertJsonPath('message.sender', 'admin')
            ->assertJsonPath('message.admin_name', $admin->name);

        Sanctum::actingAs($client);
        $this->getJson('/api/support/unread')->assertJsonPath('unread', 1);
        $this->getJson('/api/support/messages')
            ->assertOk()
            ->assertJsonCount(2, 'messages')
            ->assertJsonPath('messages.1.body', 'Claro, ¿en qué te ayudo?');
        $this->getJson('/api/support/unread')->assertJsonPath('unread', 0);
    }

    public function test_clients_only_see_their_own_conversation(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        SupportMessage::create(['user_id' => $a->id, 'sender' => 'user', 'body' => 'Mensaje privado de A']);

        Sanctum::actingAs($b);
        $this->getJson('/api/support/messages')->assertOk()->assertJsonCount(0, 'messages');
        $this->getJson('/api/admin/support/conversations')->assertForbidden();
    }

    public function test_empty_message_is_rejected(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/support/messages', ['body' => '   '])->assertStatus(422);
    }

    public function test_admins_have_no_plan(): void
    {
        $admin = $this->admin();
        User::factory()->create(['plan' => 'Premium']);
        Sanctum::actingAs($admin);

        $users = collect($this->getJson('/api/admin/users')->assertOk()->json('users'));
        $this->assertNull($users->firstWhere('role', 'admin')['plan']);
        $this->assertSame('Premium', $users->firstWhere('role', 'user')['plan']);

        $this->postJson("/api/admin/users/{$admin->id}/revert-plan")->assertStatus(422);
    }

    public function test_promoting_a_user_to_admin_clears_the_plan(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['plan' => 'Premium', 'plan_expires_at' => now()->addDays(10)]);
        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/users/{$user->id}", ['role' => 'admin', 'username' => 'nuevo_admin', 'plan' => 'Premium'])
            ->assertOk()
            ->assertJsonPath('user.plan', null)
            ->assertJsonPath('user.role', 'admin');

        $this->assertSame('Demo', $user->fresh()->plan);
        $this->assertNull($user->fresh()->plan_expires_at);
    }

    public function test_site_content_new_sections_are_saved(): void
    {
        Sanctum::actingAs($this->admin());
        $content = $this->getJson('/api/site-content')->json('content');
        $content['steps'] = [['title' => 'Paso único', 'text' => 'Descarga la app.']];
        $content['support_phone'] = '3322895974';
        $content['features'][] = ['icon' => '📍', 'title' => 'Ubicación', 'text' => 'Comparte tu ubicación.'];

        $this->putJson('/api/admin/site-content', $content)
            ->assertOk()
            ->assertJsonCount(1, 'content.steps')
            ->assertJsonCount(4, 'content.features');

        $this->getJson('/api/site-content')->assertJsonPath('content.steps.0.title', 'Paso único');
        $this->getJson('/api/admin/site-content/defaults')->assertOk()->assertJsonCount(4, 'content.steps');
    }

    public function test_admin_login_does_not_ask_for_terms(): void
    {
        $this->admin();
        $client = User::factory()->create(['terms_accepted_at' => null]);

        $this->postJson('/api/auth/check-email', ['email' => 'admin_test'])
            ->assertOk()
            ->assertJsonPath('terms_accepted', true)
            ->assertJsonPath('is_admin', true);

        $this->postJson('/api/auth/check-email', ['email' => $client->email])
            ->assertOk()
            ->assertJsonPath('terms_accepted', false)
            ->assertJsonPath('is_admin', false);
    }

    public function test_chat_can_fetch_only_new_messages(): void
    {
        $client = User::factory()->create();
        $first = SupportMessage::create(['user_id' => $client->id, 'sender' => 'user', 'body' => 'Uno']);
        SupportMessage::create(['user_id' => $client->id, 'sender' => 'admin', 'body' => 'Dos']);

        Sanctum::actingAs($client);
        $this->getJson("/api/support/messages?after={$first->id}")
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.body', 'Dos');

        Sanctum::actingAs($this->admin());
        $this->getJson("/api/admin/support/conversations/{$client->id}?after={$first->id}")
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            // El cliente ya abrió el chat: la respuesta del admin aparece como vista.
            ->assertJsonPath('read_up_to', (string) ($first->id + 1));
    }

    public function test_admin_can_close_chat_as_resolved_or_not(): void
    {
        $client = User::factory()->create();
        $admin = $this->admin();

        Sanctum::actingAs($client);
        $this->postJson('/api/support/messages', ['body' => 'Ayuda'])
            ->assertCreated()
            ->assertJsonPath('ticket.state', 'open');

        Sanctum::actingAs($admin);
        $this->postJson("/api/admin/support/conversations/{$client->id}/close", ['resolved' => true])
            ->assertOk()
            ->assertJsonPath('ticket.state', 'resolved')
            ->assertJsonPath('ticket.closed_by', $admin->name)
            ->assertJsonPath('message.sender', 'system');
        $this->postJson("/api/admin/support/conversations/{$client->id}/close", ['resolved' => false])
            ->assertStatus(422);
        $this->getJson('/api/admin/support/conversations')
            ->assertJsonPath('conversations.0.state', 'resolved')
            ->assertJsonPath('conversations.0.last_message', 'Ayuda');
        $this->getJson('/api/admin/support/unread')->assertJsonPath('unread', 0);

        // El cliente ve el chat finalizado y ya no puede escribir en él.
        Sanctum::actingAs($client);
        $this->getJson('/api/support/messages')
            ->assertJsonPath('ticket.state', 'resolved')
            ->assertJsonCount(2, 'messages');
        $this->postJson('/api/support/messages', ['body' => 'Otra duda'])
            ->assertStatus(409)
            ->assertJsonPath('ticket.state', 'resolved');

        // Para otra duda inicia un chat nuevo, que empieza vacío.
        $this->postJson('/api/support/new-chat')->assertCreated()->assertJsonPath('ticket.state', 'open');
        $this->getJson('/api/support/messages')
            ->assertJsonPath('ticket.state', 'open')
            ->assertJsonCount(0, 'messages');
        $this->postJson('/api/support/messages', ['body' => 'Otra duda'])
            ->assertCreated()
            ->assertJsonPath('ticket.state', 'open');
        $this->getJson('/api/support/messages')->assertJsonCount(1, 'messages');

        Sanctum::actingAs($admin);
        $this->postJson("/api/admin/support/conversations/{$client->id}/close", ['resolved' => false])
            ->assertJsonPath('ticket.state', 'unresolved');

        $this->assertSame(2, \App\Models\SupportTicket::where('user_id', $client->id)->count());
    }

    public function test_inbox_returns_new_admin_messages_without_marking_them_read(): void
    {
        $client = User::factory()->create();
        $mine = SupportMessage::create(['user_id' => $client->id, 'sender' => 'user', 'body' => 'Hola']);
        SupportMessage::create(['user_id' => $client->id, 'sender' => 'admin', 'body' => 'Te respondo']);

        Sanctum::actingAs($client);
        $this->getJson("/api/support/inbox?after={$mine->id}")
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.body', 'Te respondo')
            ->assertJsonPath('unread', 1);
        // Sigue sin leer: solo se marca al abrir el chat.
        $this->getJson('/api/support/unread')->assertJsonPath('unread', 1);
    }
}
