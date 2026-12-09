<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskFlag extends Model
{
    protected $fillable = [
        'message_id', 'sender_id', 'sensitive_word_id',
        'matched_term', 'category', 'action',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
