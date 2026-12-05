<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - Más secciones editables desde "Contenido Web": pasos de "Cómo funciona",
 *   subtítulo de planes, texto del pie de página y datos de contacto de soporte.
 * - Chat de soporte entre clientes y administradores (tabla support_chat_messages:
 *   la base de producción ya tiene otra tabla support_messages con otro diseño).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_contents', function (Blueprint $table): void {
            $table->json('steps')->nullable();
            $table->string('plans_subtitle', 300)->nullable();
            $table->string('footer_text', 300)->nullable();
            $table->string('support_email', 255)->nullable();
            $table->string('support_phone', 20)->nullable();
        });

        Schema::create('support_chat_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('sender', 10); // 'user' | 'admin'
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_chat_messages');

        Schema::table('site_contents', function (Blueprint $table): void {
            $table->dropColumn(['steps', 'plans_subtitle', 'footer_text', 'support_email', 'support_phone']);
        });
    }
};
