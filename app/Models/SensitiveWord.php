<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SensitiveWord extends Model
{
    protected $fillable = ['pattern', 'category', 'action', 'is_regex', 'active'];

    protected function casts(): array
    {
        return [
            'is_regex' => 'boolean',
            'active' => 'boolean',
        ];
    }
}
