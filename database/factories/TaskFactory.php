<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Task;
use App\Models\TaskStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'organization_id' => Organization::factory(),
            'status_id' => TaskStatus::factory(),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'deadline_at' => fake()->optional()->dateTimeBetween('now', '+30 days'),
            'created_by' => User::factory()->manager(),
            'updated_by' => User::factory()->manager(),
        ];
    }
}
