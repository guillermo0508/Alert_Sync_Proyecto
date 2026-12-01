<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    private function tinyJpeg(): string
    {
        $img = imagecreatetruecolor(4, 4);
        ob_start();
        imagejpeg($img);

        return base64_encode(ob_get_clean());
    }

    public function test_upload_show_and_delete_photo(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/auth/photo')->assertOk()->assertJsonPath('photo', null);

        $this->putJson('/api/auth/photo', ['photo' => $this->tinyJpeg()])
            ->assertOk()->assertJsonPath('user.photo_updated_at', fn ($v) => $v !== null);
        $this->assertStringStartsWith('data:image/jpeg;base64,', $this->getJson('/api/auth/photo')->json('photo'));
        $this->assertArrayNotHasKey('profile_photo', $this->getJson('/api/auth/me')->json('user'));

        $this->deleteJson('/api/auth/photo')->assertOk()->assertJsonPath('user.photo_updated_at', null);
    }

    public function test_rejects_non_images(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->putJson('/api/auth/photo', ['photo' => base64_encode('hola')])->assertStatus(422);
    }
}
