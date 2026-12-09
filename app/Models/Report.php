<?php

namespace App\Models;

use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends Model
{
    protected $fillable = [
        'reporter_id', 'reported_user_id', 'message_id', 'channel_id',
        'category', 'description', 'status',
        'investigation_notes', 'resolution', 'handled_by',
        'triaged_at', 'investigated_at', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'triaged_at' => 'datetime',
            'investigated_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function status(): ReportStatus
    {
        return ReportStatus::from($this->status);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }
}
