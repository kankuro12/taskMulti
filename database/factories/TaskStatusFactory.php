<?php

namespace Database\Factories;

use App\Models\TaskStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TaskStatus>
 */
class TaskStatusFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->randomElement(['Backlog', 'Ready', 'Doing', 'Review', 'Done']).'-'.fake()->randomNumber(3);

        return [
            'uuid' => (string) Str::uuid(),
            'name' => $name,
            'slug' => Str::slug($name),
            'color' => fake()->randomElement(['primary', 'success', 'warning', 'danger', 'info', 'dark']),
            'sort_order' => fake()->numberBetween(0, 20),
            'is_default' => false,
            'is_active' => true,
        ];
    }

    public function default(): static
    {
        return $this->state(fn () => [
            'is_default' => true,
            'sort_order' => 0,
        ]);
    }
}
