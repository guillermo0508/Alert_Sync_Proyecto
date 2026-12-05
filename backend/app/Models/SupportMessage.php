<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'ticket_id', 'sender', 'admin_id', 'body', 'read_at'])]
class SupportMessage extends Model
{
    protected $table = 'support_chat_messages';

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function toChatArray(): array
    {
        return [
            'id' => (string) $this->id,
            'sender' => $this->sender,
            'admin_name' => $this->sender === 'admin' ? ($this->admin?->name ?? 'Soporte AlertSync') : null,
            'body' => $this->body,
            'read' => $this->read_at !== null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
