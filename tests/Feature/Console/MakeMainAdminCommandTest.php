<?php

use App\Models\User;

test('main admin command creates a promoted admin user', function () {
    $this->artisan('make:admin', [
        'name' => 'Boss',
        'email' => 'boss@example.com',
        '--password' => 'password123',
    ])->assertSuccessful();

    $this->assertDatabaseHas('users', [
        'email' => 'boss@example.com',
        'is_main_admin' => true,
        'can_manage_tasks' => true,
        'is_active' => true,
    ]);
});

test('main admin command demotes previous admin', function () {
    User::factory()->mainAdmin()->create(['email' => 'old@example.com']);

    $this->artisan('make:admin', [
        'name' => 'New Boss',
        'email' => 'new@example.com',
        '--password' => 'password123',
    ])->assertSuccessful();

    $this->assertDatabaseHas('users', ['email' => 'old@example.com', 'is_main_admin' => false]);
    $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'is_main_admin' => true]);
});

test('main admin command prompts for missing values', function () {
    $this->artisan('make:admin')
        ->expectsQuestion('Name', 'Prompted Admin')
        ->expectsQuestion('Email', 'prompted@example.com')
        ->expectsQuestion('Password', 'password123')
        ->assertSuccessful();

    $this->assertDatabaseHas('users', [
        'email' => 'prompted@example.com',
        'name' => 'Prompted Admin',
        'is_main_admin' => true,
    ]);
});
