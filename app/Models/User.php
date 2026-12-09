<?php

namespace App\Models;

use App\Enums\RoleEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;
    use Notifiable;

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_active_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'locked_until' => 'datetime',
            'failed_attempts' => 'integer',
        ];
    }

    // ---- Relationships -----------------------------------------------------

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function channels(): BelongsToMany
    {
        return $this->belongsToMany(Channel::class)
            ->withPivot(['channel_role', 'muted_at', 'last_read_at'])
            ->withTimestamps();
    }

    public function passwordHistories(): HasMany
    {
        return $this->hasMany(PasswordHistory::class);
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(Block::class, 'blocker_id');
    }

    // ---- Role helpers ------------------------------------------------------

    public function role(): RoleEnum
    {
        return RoleEnum::from($this->role);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === RoleEnum::SuperAdmin->value;
    }

    public function isDepartmentAdmin(): bool
    {
        return $this->role === RoleEnum::DepartmentAdmin->value;
    }

    public function isMember(): bool
    {
        return $this->role === RoleEnum::Member->value;
    }

    public function isAdmin(): bool
    {
        return $this->isSuperAdmin() || $this->isDepartmentAdmin();
    }

    // ---- Status helpers ----------------------------------------------------

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /**
     * Whether this user has blocked the given user id.
     */
    public function hasBlocked(int $userId): bool
    {
        return $this->blocks()->where('blocked_id', $userId)->exists();
    }
}
