<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Los 10 datos del reloj: además de pulso, oxígeno, pasos, temperatura y batería. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_readings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('resting_heart_rate')->nullable();
            $table->unsignedSmallInteger('hrv')->nullable();
            $table->decimal('respiratory_rate', 4, 1)->nullable();
            $table->unsignedInteger('active_calories')->nullable();
            $table->decimal('distance_km', 7, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('device_readings', function (Blueprint $table): void {
            $table->dropColumn(['resting_heart_rate', 'hrv', 'respiratory_rate', 'active_calories', 'distance_km']);
        });
    }
};
