<?php

namespace Database\Factories;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceRecord>
 */
class AttendanceRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $clockedInAt = fake()->dateTimeBetween('-2 weeks');

        return [
            'user_id' => User::factory(),
            'clocked_in_at' => $clockedInAt,
            'clocked_out_at' => fake()->optional()->dateTimeBetween($clockedInAt),
        ];
    }
}
