<?php

use App\Models\Organization;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskChecklistItem;
use App\Models\TaskStatus;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('managers can create update and delete tasks', function () {
    $manager = User::factory()->manager()->create();
    $organization = Organization::factory()->create();
    $status = TaskStatus::factory()->default()->create();
    $assignee = User::factory()->create();

    $this->actingAs($manager)
        ->post(route('tasks.store'), [
            'title' => 'Build offline board',
            'description' => 'Implement bootstrap dashboard',
            'deadline_at' => '2030-01-15 10:00:00',
            'organization_id' => $organization->id,
            'status_id' => $status->id,
            'assignee_ids' => [$assignee->id],
            'checklist' => [
                ['title' => 'Cache shell', 'sort_order' => 0, 'is_completed' => false],
            ],
        ])
        ->assertRedirect();

    $task = Task::query()->first();

    expect($task)->not->toBeNull();
    expect($task->title)->toBe('Build offline board');
    expect($task->deadline_at?->toDateTimeString())->toBe('2030-01-15 10:00:00');
    expect($task->assignees->pluck('id')->all())->toBe([$assignee->id]);

    $doneStatus = TaskStatus::factory()->create();

    $this->actingAs($manager)
        ->put(route('tasks.update', $task), [
            'title' => 'Build offline board v2',
            'description' => 'Updated description',
            'organization_id' => $organization->id,
            'status_id' => $doneStatus->id,
            'assignee_ids' => [$assignee->id],
            'checklist' => [
                ['uuid' => $task->checklistItems()->first()->uuid, 'title' => 'Cache shell', 'sort_order' => 0, 'is_completed' => true],
            ],
        ])
        ->assertRedirect();

    expect($task->fresh()->title)->toBe('Build offline board v2');
    expect($task->fresh()->status_id)->toBe($doneStatus->id);
    expect($task->fresh()->checklistItems()->first()->is_completed)->toBeTrue();

    $this->actingAs($manager)
        ->delete(route('tasks.destroy', $task))
        ->assertRedirect();

    expect(Task::withTrashed()->find($task->id)?->deleted_at)->not->toBeNull();
});

test('assigned regular users can update their task status and checklist only', function () {
    $manager = User::factory()->manager()->create();
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $backlog = TaskStatus::factory()->default()->create();
    $done = TaskStatus::factory()->create();

    $task = Task::factory()->create([
        'organization_id' => $organization->id,
        'status_id' => $backlog->id,
        'created_by' => $manager->id,
        'updated_by' => $manager->id,
    ]);

    TaskAssignment::query()->create([
        'task_id' => $task->id,
        'user_id' => $user->id,
        'assigned_by' => $manager->id,
    ]);

    $item = TaskChecklistItem::factory()->create(['task_id' => $task->id]);

    $this->actingAs($user)
        ->put(route('tasks.update', $task), [
            'title' => 'Should be ignored',
            'status_id' => $done->id,
            'checklist' => [
                ['uuid' => $item->uuid, 'title' => $item->title, 'sort_order' => 0, 'is_completed' => true],
            ],
        ])
        ->assertRedirect();

    $task->refresh();
    $item->refresh();

    expect($task->title)->not->toBe('Should be ignored');
    expect($task->status_id)->toBe($done->id);
    expect($item->is_completed)->toBeTrue();
});

test('managers can upload multiple media files for a task', function () {
    Storage::fake('public');

    $manager = User::factory()->manager()->create();
    $task = Task::factory()->create([
        'created_by' => $manager->id,
        'updated_by' => $manager->id,
    ]);

    $this->actingAs($manager)
        ->postJson(route('tasks.media.store', ['task' => $task->uuid]), [
            'media' => [
                UploadedFile::fake()->create('design.webp', 400, 'image/webp'),
                UploadedFile::fake()->create('walkthrough.mp4', 2000, 'video/mp4'),
            ],
        ])
        ->assertSuccessful()
        ->assertJsonCount(2, 'media');

    expect($task->fresh()->mediaItems()->count())->toBe(2);
    Storage::disk('public')->assertExists($task->fresh()->mediaItems()->first()->path);
});
