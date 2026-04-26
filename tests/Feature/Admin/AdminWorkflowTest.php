<?php

use App\Models\TaskStatus;
use App\Models\User;

test('main admin can create users and statuses', function () {
    $admin = User::factory()->mainAdmin()->create();

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'name' => 'Worker',
            'email' => 'worker@example.com',
            'password' => 'password123',
            'can_manage_tasks' => '1',
            'is_active' => '1',
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post(route('admin.statuses.store'), [
            'name' => 'Review',
            'color' => 'info',
            'sort_order' => 2,
            'is_active' => '1',
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('users', ['email' => 'worker@example.com', 'can_manage_tasks' => true]);
    $this->assertDatabaseHas('task_statuses', ['name' => 'Review']);
});

test('managers cannot access main admin screens', function () {
    $manager = User::factory()->manager()->create();

    $this->actingAs($manager)->get(route('admin.users.index'))->assertForbidden();
    $this->actingAs($manager)->get(route('admin.statuses.index'))->assertForbidden();
});
