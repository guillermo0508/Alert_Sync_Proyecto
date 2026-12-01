<?php

namespace Tests\Feature;

use App\Mail\SosAudio;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Audio grabado al activar el SOS: se guarda y se manda adjunto a los contactos. */
class AlertAudioTest extends TestCase
{
    use RefreshDatabase;

    private function sosWithContact(): array
    {
        Mail::fake();
        $user = User::factory()->create(['plan' => 'Premium']);
        Sanctum::actingAs($user);
        Contact::create(['user_id' => $user->id, 'name' => 'Mamá', 'email' => 'mama@example.com',
            'verified' => true, 'notify_email' => true, 'priority' => 1]);
        $alertId = $this->postJson('/api/alerts/sos', ['source' => 'mobile'])->assertCreated()->json('alert.id');

        return [$user, $alertId];
    }

    public function test_audio_is_saved_and_emailed_as_attachment(): void
    {
        [, $alertId] = $this->sosWithContact();
        $audio = base64_encode(str_repeat("\x00\x01audio", 200));

        $this->postJson("/api/alerts/{$alertId}/audio", ['audio' => $audio, 'mime' => 'audio/mp4', 'duration' => 20])
            ->assertOk()->assertJsonPath('alert.has_audio', true);

        Mail::assertSent(SosAudio::class, fn ($m) => $m->hasTo('mama@example.com') && $m->durationSeconds === 20
            && count($m->attachments()) === 1);

        // La lista de alertas no trae el audio, solo has_audio.
        $alert = collect($this->getJson('/api/alerts')->json('alerts'))->firstWhere('id', $alertId);
        $this->assertTrue($alert['has_audio']);
        $this->assertArrayNotHasKey('audio', $alert);

        $this->assertStringStartsWith('data:audio/mp4;base64,', $this->getJson("/api/alerts/{$alertId}/audio")->json('audio'));
    }

    public function test_cancelled_alert_does_not_email_audio(): void
    {
        [, $alertId] = $this->sosWithContact();
        $this->postJson("/api/alerts/{$alertId}/cancel")->assertOk();

        $this->postJson("/api/alerts/{$alertId}/audio", ['audio' => base64_encode(str_repeat('x', 500)), 'duration' => 5])
            ->assertOk();
        Mail::assertNotSent(SosAudio::class);
    }
}
