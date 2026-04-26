<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\TaskStatus;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::factory()->mainAdmin()->create([
            'name' => 'Main Admin',
            'email' => 'admin@example.com',
        ]);

        User::factory()->manager()->create([
            'name' => 'Task Manager',
            'email' => 'manager@example.com',
        ]);

        User::factory()->create([
            'name' => 'Team User',
            'email' => 'user@example.com',
        ]);

        Organization::factory()->create(['name' => 'Acme Ops', 'slug' => 'acme-ops']);
        TaskStatus::factory()->default()->create(['name' => 'Backlog', 'slug' => 'backlog', 'color' => 'secondary']);
        TaskStatus::factory()->create(['name' => 'Doing', 'slug' => 'doing', 'color' => 'warning', 'sort_order' => 1]);
        TaskStatus::factory()->create(['name' => 'Done', 'slug' => 'done', 'color' => 'success', 'sort_order' => 2]);
    }
}
