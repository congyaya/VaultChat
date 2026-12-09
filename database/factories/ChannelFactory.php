<?php

namespace Database\Factories;

use App\Models\Channel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Channel>
 */
class ChannelFactory extends Factory
{
    protected $model = Channel::class;

    public function definition(): array
    {
        return [
            'name' => ucfirst($this->faker->unique()->words(2, true)),
            'type' => 'department',
            'description' => $this->faker->sentence(),
            'retention_days' => null,
            'retention_indefinite' => false,
        ];
    }

    public function direct(): static
    {
        return $this->state(fn () => ['type' => 'direct', 'department_id' => null]);
    }
}
