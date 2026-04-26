<?php

use App\Models\Organization;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskChecklistItem;
use App\Models\TaskStatus;
use App\Models\User;
use Carbon\Carbon;

test('bootstrap returns accessible tasks and metadata', function () {
    $manager = User::factory()->manager()->create();
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $status = TaskStatus::factory()->default()->create();
    $task = Task::factory()->create([
        'organization_id' => $organization->id,
        'status_id' => $status->id,
        'created_by' => $manager->id,
        'updated_by' => $manager->id,
    ]);

    TaskAssignment::query()->create([
        'task_id' => $task->id,
        'user_id' => $user->id,
        'assigned_by' => $manager->id,
    ]);

    TaskChecklistItem::factory()->create([
        'task_id' => $task->id,
        'title' => 'Ship offline cache',
    ]);

    $this->actingAs($user)
        ->getJson(route('sync.bootstrap'))
        ->assertSuccessful()
        ->assertJsonPath('tasks.0.uuid', $task->uuid)
        ->assertJsonPath('organizations.0.uuid', $organization->uuid)
        ->assertJsonPath('statuses.0.uuid', $status->uuid);
});

test('pull only returns changed tasks after a cursor', function () {
    Carbon::setTestNow(now());

    $manager = User::factory()->manager()->create();
    $organization = Organization::factory()->create();
    $status = TaskStatus::factory()->default()->create();
    $task = Task::factory()->create([
        'organization_id' => $organization->id,
        'status_id' => $status->id,
        'created_by' => $manager->id,
        'updated_by' => $manager->id,
    ]);

    $cursor = now()->toIso8601String();

    Carbon::setTestNow(now()->addSecond());
    $task->update(['title' => 'Changed title', 'updated_by' => $manager->id]);

    $this->actingAs($manager)
        ->getJson(route('sync.pull', ['since' => $cursor]))
        ->assertSuccessful()
        ->assertJsonCount(1, 'tasks')
        ->assertJsonPath('tasks.0.title', 'Changed title');

    Carbon::setTestNow();
});

test('push upserts task changes from offline queue', function () {
    $manager = User::factory()->manager()->create();
    $organization = Organization::factory()->create();
    $status = TaskStatus::factory()->default()->create();

    $response = $this->actingAs($manager)
        ->postJson(route('sync.push'), [
            'operations' => [[
                'entity' => 'task',
                'action' => 'upsert',
                'payload' => [
                    'uuid' => (string) str()->uuid(),
                    'title' => 'Offline draft',
                    'description' => 'Created offline',
                    'deadline_at' => now()->addDays(5)->toIso8601String(),
                    'organization_uuid' => $organization->uuid,
                    'status_uuid' => $status->uuid,
                    'assignee_ids' => [],
                    'checklist' => [
                        [
                            'uuid' => (string) str()->uuid(),
                            'title' => 'Sync later',
                            'sort_order' => 0,
                            'is_completed' => false,
                        ],
                    ],
                ],
            ]],
        ]);

    $response->assertSuccessful()
        ->assertJsonPath('tasks.0.title', 'Offline draft')
        ->assertJsonPath('tasks.0.deadline_at', fn (string $value) => str($value)->isNotEmpty());
    $this->assertDatabaseHas('tasks', ['title' => 'Offline draft']);
});
