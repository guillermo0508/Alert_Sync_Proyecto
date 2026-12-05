<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cada conversación de soporte se agrupa en un "chat" que el administrador puede
 * finalizar indicando si el problema se resolvió o no.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_chat_tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('open'); // 'open' | 'closed'
            $table->boolean('resolved')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::table('support_chat_messages', function (Blueprint $table): void {
            $table->foreignId('ticket_id')->nullable()->constrained('support_chat_tickets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('support_chat_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('ticket_id');
        });

        Schema::dropIfExists('support_chat_tickets');
    }
};
