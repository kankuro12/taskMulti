<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkLog>
 */
class WorkLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'logged_at' => fake()->dateTimeBetween('-2 weeks'),
            'work_summary' => fake()->paragraph(),
        ];
    }
}
