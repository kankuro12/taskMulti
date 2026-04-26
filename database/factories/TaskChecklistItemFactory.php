<?php

namespace Database\Factories;

use App\Models\Task;
use App\Models\TaskChecklistItem;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TaskChecklistItem>
 */
class TaskChecklistItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'task_id' => Task::factory(),
            'title' => fake()->sentence(3),
            'sort_order' => fake()->numberBetween(0, 10),
            'is_completed' => false,
            'completed_at' => null,
            'completed_by' => null,
        ];
    }
}
