<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un chat de soporte: abierto mientras se atiende, cerrado como resuelto o no resuelto. */
#[Fillable(['user_id', 'status', 'resolved', 'closed_by', 'closed_at'])]
class SupportTicket extends Model
{
    protected $table = 'support_chat_tickets';

    protected function casts(): array
    {
        return [
            'resolved' => 'boolean',
            'closed_at' => 'datetime',
        ];
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** Chat abierto del cliente; se crea uno nuevo si el anterior ya se finalizó. */
    public static function openFor(int|string $userId): self
    {
        return static::where('user_id', $userId)->where('status', 'open')->latest('id')->first()
            ?? static::create(['user_id' => $userId, 'status' => 'open']);
    }

    public static function latestFor(int|string $userId): ?self
    {
        return static::where('user_id', $userId)->latest('id')->first();
    }

    /** 'open' | 'resolved' | 'unresolved' */
    public function state(): string
    {
        if ($this->status === 'open') {
            return 'open';
        }

        return $this->resolved ? 'resolved' : 'unresolved';
    }

    public function toChatArray(): array
    {
        return [
            'id' => (string) $this->id,
            'state' => $this->state(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'closed_by' => $this->closer?->name,
        ];
    }
}
