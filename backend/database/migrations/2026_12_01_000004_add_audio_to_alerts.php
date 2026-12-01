<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Audio grabado al activar el SOS (base64; el disco de Render gratuito no es permanente). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alerts', function (Blueprint $table): void {
            $table->longText('audio')->nullable();
            $table->string('audio_mime', 40)->nullable();
            $table->unsignedSmallInteger('audio_duration')->nullable();
            $table->timestamp('audio_uploaded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('alerts', function (Blueprint $table): void {
            $table->dropColumn(['audio', 'audio_mime', 'audio_duration', 'audio_uploaded_at']);
        });
    }
};
