<?php

namespace Database\Factories;

use App\Enums\RoleEnum;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'username' => Str::lower($this->faker->unique()->userName()),
            'display_name' => $this->faker->name(),
            'email' => $this->faker->unique()->safeEmail(),
            // A known-strong default that satisfies the complexity policy.
            'password' => Hash::make('Compliance!2026'),
            'role' => RoleEnum::Member->value,
            // Always present (the column exists on every row) so models created
            // without an explicit department still carry the attribute under
            // Eloquent strict mode; callers override it when scoping matters.
            'department_id' => null,
            'status' => 'active',
            'last_active_at' => now(),
            'password_changed_at' => now(),
            'failed_attempts' => 0,
        ];
    }

    public function superAdmin(): static
    {
        return $this->state(fn () => ['role' => RoleEnum::SuperAdmin->value]);
    }

    public function departmentAdmin(): static
    {
        return $this->state(fn () => ['role' => RoleEnum::DepartmentAdmin->value]);
    }

    public function deactivated(): static
    {
        return $this->state(fn () => ['status' => 'deactivated']);
    }
}
