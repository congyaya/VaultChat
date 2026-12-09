<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Message extends Model
{
    use HasFactory;

    protected $fillable = [
        'channel_id', 'sender_id', 'type',
        'body_ciphertext', 'body_iv', 'body_length',
        'fingerprint', 'delivered_at', 'edited_at', 'deleted_at',
        'risk_flagged', 'meta', 'sequence',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'risk_flagged' => 'boolean',
            'body_length' => 'integer',
            'sequence' => 'integer',
            'delivered_at' => 'datetime',
            'edited_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    // The search_vector column is managed via raw SQL; never mass-expose it.
    protected $hidden = ['search_vector', 'body_ciphertext', 'body_iv'];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function reads(): HasMany
    {
        return $this->hasMany(MessageRead::class);
    }

    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }

    public function isEditable(): bool
    {
        if ($this->isDeleted()) {
            return false;
        }

        $window = (int) config('vaultchat.messages.edit_window_minutes');

        return $this->created_at->copy()->addMinutes($window)->isFuture();
    }
}
