<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foto de perfil (JPEG reducido, en base64) para que la web muestre la misma foto que el iPhone y
 * el reloj. Se guarda en la base de datos porque el disco de Render (plan gratuito) se borra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->longText('profile_photo')->nullable();
            $table->timestamp('profile_photo_updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['profile_photo', 'profile_photo_updated_at']);
        });
    }
};
