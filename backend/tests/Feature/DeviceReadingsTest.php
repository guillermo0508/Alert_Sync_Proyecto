<?php

namespace Tests\Feature;

use App\Models\DeviceReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeviceReadingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_watch_reading_is_stored_and_shown_as_latest(): void
    {
        $me = User::factory()->create(['plan' => 'Básico']);
        Sanctum::actingAs($me);

        $this->postJson('/api/readings', ['device' => 'watch', 'heart_rate' => 72, 'spo2' => 98, 'steps' => 4200, 'battery' => 80])
            ->assertCreated();
        $this->postJson('/api/readings', ['device' => 'mobile', 'latitude' => 20.6736, 'longitude' => -103.344, 'accuracy' => 12])
            ->assertCreated();

        $this->getJson('/api/readings/latest')
            ->assertOk()
            ->assertJsonPath('vitals.heart_rate.value', 72)
            ->assertJsonPath('vitals.heart_rate.device', 'watch')
            ->assertJsonPath('vitals.spo2.value', 98)
            ->assertJsonPath('location.lat', 20.6736)
            ->assertJsonPath('location.device', 'mobile')
            ->assertJsonPath('devices.watch.online', true)
            ->assertJsonPath('devices.watch.battery', 80)
            ->assertJsonPath('devices.mobile.online', true);
    }

    public function test_rejects_empty_or_invalid_readings(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/readings', ['device' => 'watch'])->assertStatus(422);
        $this->postJson('/api/readings', ['device' => 'tv', 'heart_rate' => 70])->assertStatus(422);
        $this->postJson('/api/readings', ['device' => 'watch', 'heart_rate' => 900])->assertStatus(422);
        $this->postJson('/api/readings', ['device' => 'mobile', 'latitude' => 20.1])->assertStatus(422);
    }

    public function test_users_only_see_their_own_readings(): void
    {
        $other = User::factory()->create();
        DeviceReading::create(['user_id' => $other->id, 'device' => 'watch', 'heart_rate' => 110, 'recorded_at' => now()]);

        Sanctum::actingAs(User::factory()->create(['plan' => 'Premium']));
        $this->getJson('/api/readings/latest')->assertOk()->assertJsonPath('vitals.heart_rate', null)
            ->assertJsonPath('devices.watch.online', false);
        $this->getJson('/api/readings')->assertOk()->assertJsonCount(0, 'readings');
    }

    public function test_history_is_premium_only_and_filtered_by_range(): void
    {
        $premium = User::factory()->create(['plan' => 'Premium']);
        DeviceReading::create(['user_id' => $premium->id, 'device' => 'watch', 'heart_rate' => 60, 'recorded_at' => now()->subHours(30)]);
        DeviceReading::create(['user_id' => $premium->id, 'device' => 'watch', 'heart_rate' => 70, 'recorded_at' => now()->subHours(2)]);
        DeviceReading::create(['user_id' => $premium->id, 'device' => 'watch', 'heart_rate' => 80, 'recorded_at' => now()->subMinutes(5)]);

        Sanctum::actingAs($premium);
        $this->getJson('/api/readings?range=24h')->assertOk()->assertJsonPath('locked', false)
            ->assertJsonCount(2, 'readings')->assertJsonPath('readings.0.heart_rate', 70);
        $this->getJson('/api/readings?range=7d')->assertOk()->assertJsonCount(3, 'readings');

        Sanctum::actingAs(User::factory()->create(['plan' => 'Básico']));
        $this->getJson('/api/readings')->assertOk()->assertJsonPath('locked', true)->assertJsonCount(0, 'readings');
    }

    public function test_old_readings_are_pruned_and_future_dates_clamped(): void
    {
        $me = User::factory()->create();
        DeviceReading::create(['user_id' => $me->id, 'device' => 'watch', 'heart_rate' => 60, 'recorded_at' => now()->subDays(40)]);

        Sanctum::actingAs($me);
        $this->postJson('/api/readings', ['device' => 'watch', 'heart_rate' => 75, 'recorded_at' => now()->addDay()->toIso8601String()])
            ->assertCreated();

        $this->assertSame(1, DeviceReading::where('user_id', $me->id)->count());
        $this->assertTrue(DeviceReading::first()->recorded_at->lte(now()));
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/readings/latest')->assertUnauthorized();
        $this->postJson('/api/readings', ['device' => 'watch', 'heart_rate' => 70])->assertUnauthorized();
    }

    public function test_stores_and_returns_all_ten_watch_vitals(): void
    {
        \Laravel\Sanctum\Sanctum::actingAs(\App\Models\User::factory()->create(['plan' => 'Premium']));
        $this->postJson('/api/readings', [
            'device' => 'watch', 'heart_rate' => 80, 'spo2' => 97, 'steps' => 4000, 'skin_temp' => 34.9,
            'resting_heart_rate' => 62, 'hrv' => 45, 'respiratory_rate' => 14.5, 'active_calories' => 320,
            'distance_km' => 2.75, 'battery' => 70,
        ])->assertCreated();

        $v = $this->getJson('/api/readings/latest')->assertOk()->json('vitals');
        $this->assertSame(62, $v['resting_heart_rate']['value']);
        $this->assertSame(45, $v['hrv']['value']);
        $this->assertEquals(14.5, $v['respiratory_rate']['value']);
        $this->assertSame(320, $v['active_calories']['value']);
        $this->assertEquals(2.75, $v['distance_km']['value']);
    }

    public function test_history_with_many_readings_reaches_the_newest(): void
    {
        $me = User::factory()->create(['plan' => 'Premium']);
        $start = now()->subHours(5);
        $rows = [];
        // Una lectura cada 5 s durante 5 horas = 3600 lecturas.
        for ($i = 0; $i < 3600; $i++) {
            $rows[] = ['user_id' => $me->id, 'device' => 'watch', 'heart_rate' => 60 + ($i % 40),
                'recorded_at' => $start->copy()->addSeconds($i * 5), 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DeviceReading::insert($chunk);
        }

        Sanctum::actingAs($me);
        $readings = $this->getJson('/api/readings?range=24h')->assertOk()->json('readings');

        $this->assertLessThanOrEqual(1501, count($readings));
        $newest = end($readings);
        $this->assertSame(60 + (3599 % 40), $newest['heart_rate']);
        $this->assertTrue(\Illuminate\Support\Carbon::parse($newest['recorded_at'])->greaterThan(now()->subMinutes(1)));
    }
}
