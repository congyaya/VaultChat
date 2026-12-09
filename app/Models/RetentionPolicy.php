<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RetentionPolicy extends Model
{
    protected $fillable = ['scope', 'channel_id', 'retention_days', 'updated_by'];

    protected function casts(): array
    {
        return ['retention_days' => 'integer'];
    }
}
