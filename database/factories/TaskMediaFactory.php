<?php

namespace Database\Factories;

use App\Models\Task;
use App\Models\TaskMedia;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TaskMedia>
 */
class TaskMediaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'task_id' => Task::factory(),
            'disk' => 'public',
            'path' => 'task-media/'.fake()->uuid().'.webp',
            'media_type' => 'image',
            'mime_type' => 'image/webp',
            'size' => fake()->numberBetween(1024, 1024 * 1000),
            'original_name' => fake()->word().'.webp',
        ];
    }
}
