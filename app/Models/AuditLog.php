<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Append-only audit record. Updates/deletes are blocked by a DB trigger.
class AuditLog extends Model
{
    public const UPDATED_AT = null; // immutable; only created_at is tracked

    protected $fillable = [
        'actor_id', 'action', 'subject_type', 'subject_id',
        'context', 'ip_address', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
