<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Export extends Model
{
    protected $fillable = [
        'requested_by', 'filters', 'status', 'file_path',
        'checksum_sha256', 'message_count', 'archive_password_hint',
        'error', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'message_count' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
