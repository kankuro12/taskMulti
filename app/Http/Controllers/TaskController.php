<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Models\Organization;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskChecklistItem;
use App\Models\TaskStatus;
use App\Support\ReferenceDataCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TaskController extends Controller
{
    public function store(StoreTaskRequest $request, ReferenceDataCache $referenceDataCache): RedirectResponse|JsonResponse
    {
        $organizationCreated = false;

        $task = DB::transaction(function () use ($request, &$organizationCreated): Task {
            $organization = $this->resolveOrganization(
                $request->integer('organization_id') ?: null,
                $request->string('organization_name')->toString(),
                $organizationCreated,
            );

            $task = Task::query()->create([
                'organization_id' => $organization->id,
                'status_id' => $request->integer('status_id'),
                'title' => $request->string('title')->toString(),
                'description' => $request->input('description'),
                'deadline_at' => $request->date('deadline_at'),
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            $this->syncAssignments($task, $request->input('assignee_ids', []), $request->user()->id);
            $this->syncChecklist($task, $request->input('checklist', []), $request->user()->id, false);

            return $task->load(['organization', 'status', 'assignees', 'checklistItems', 'mediaItems']);
        });

        if ($organizationCreated) {
            $referenceDataCache->forgetOrganizations();
        }

        if ($request->expectsJson()) {
            return response()->json(['task' => $task]);
        }

        return back()->with('status', 'Task created.');
    }

    public function update(UpdateTaskRequest $request, Task $task, ReferenceDataCache $referenceDataCache): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $task);

        $organizationCreated = false;

        DB::transaction(function () use ($request, $task, &$organizationCreated): void {
            if ($request->user()->canManageTasks()) {
                $organization = $this->resolveOrganization(
                    $request->integer('organization_id') ?: $task->organization_id,
                    $request->string('organization_name')->toString(),
                    $organizationCreated,
                );

                $task->fill([
                    'organization_id' => $organization->id,
                    'status_id' => $request->integer('status_id') ?: $task->status_id,
                    'title' => $request->input('title', $task->title),
                    'description' => $request->input('description', $task->description),
                    'deadline_at' => $request->filled('deadline_at') ? $request->date('deadline_at') : $task->deadline_at,
                    'updated_by' => $request->user()->id,
                ])->save();

                if ($request->has('assignee_ids')) {
                    $this->syncAssignments($task, $request->input('assignee_ids', []), $request->user()->id);
                }
            } else {
                if ($request->filled('status_id')) {
                    $task->update([
                        'status_id' => $request->integer('status_id'),
                        'updated_by' => $request->user()->id,
                    ]);
                }
            }

            if ($request->boolean('finish_all')) {
                $task->checklistItems()->update([
                    'is_completed' => true,
                    'completed_at' => now(),
                    'completed_by' => $request->user()->id,
                ]);
            }

            if ($request->has('checklist')) {
                $this->syncChecklist($task, $request->input('checklist', []), $request->user()->id, ! $request->user()->canManageTasks());
            }
        });

        if ($organizationCreated) {
            $referenceDataCache->forgetOrganizations();
        }

        $task->load(['organization', 'status', 'assignees', 'checklistItems', 'mediaItems']);

        if ($request->expectsJson()) {
            return response()->json(['task' => $task]);
        }

        return back()->with('status', 'Task updated.');
    }

    public function destroy(Task $task): RedirectResponse|JsonResponse
    {
        $this->authorize('delete', $task);

        $task->delete();

        if (request()->expectsJson()) {
            return response()->json(status: 204);
        }

        return back()->with('status', 'Task deleted.');
    }

    private function resolveOrganization(?int $organizationId, string $organizationName, bool &$organizationCreated = false): Organization
    {
        if ($organizationId) {
            return Organization::query()->findOrFail($organizationId);
        }

        abort_if(blank($organizationName), 422, 'Organization is required.');

        $organization = Organization::query()->firstOrCreate(
            ['name' => $organizationName],
            ['slug' => Str::slug($organizationName), 'is_active' => true],
        );

        if ($organization->wasRecentlyCreated) {
            $organizationCreated = true;
        }

        return $organization;
    }

    private function syncAssignments(Task $task, array $assigneeIds, int $actorId): void
    {
        $assigneeIds = collect($assigneeIds)->map(fn ($value) => (int) $value)->unique()->values();

        TaskAssignment::query()
            ->where('task_id', $task->id)
            ->whereNotIn('user_id', $assigneeIds->all())
            ->get()
            ->each
            ->delete();

        foreach ($assigneeIds as $userId) {
            $assignment = TaskAssignment::withTrashed()->firstOrNew([
                'task_id' => $task->id,
                'user_id' => $userId,
            ]);

            $assignment->assigned_by = $actorId;
            $assignment->deleted_at = null;
            $assignment->save();
        }
    }

    private function syncChecklist(Task $task, array $items, int $actorId, bool $restrictToExisting): void
    {
        $seen = collect();

        foreach ($items as $index => $item) {
            $itemUuid = $item['uuid'] ?? null;
            $checklistItem = $itemUuid
                ? TaskChecklistItem::withTrashed()->where('task_id', $task->id)->where('uuid', $itemUuid)->first()
                : null;

            if ($restrictToExisting && ! $checklistItem) {
                continue;
            }

            if (! $checklistItem) {
                $checklistItem = new TaskChecklistItem([
                    'task_id' => $task->id,
                ]);
            }

            $checklistItem->title = $item['title'];
            $checklistItem->sort_order = $item['sort_order'] ?? $index;
            $checklistItem->is_completed = (bool) ($item['is_completed'] ?? false);
            $checklistItem->completed_at = $checklistItem->is_completed ? now() : null;
            $checklistItem->completed_by = $checklistItem->is_completed ? $actorId : null;
            $checklistItem->deleted_at = null;
            $checklistItem->save();

            $seen->push($checklistItem->id);
        }

        if (! $restrictToExisting) {
            TaskChecklistItem::query()
                ->where('task_id', $task->id)
                ->when($seen->isNotEmpty(), fn ($query) => $query->whereNotIn('id', $seen->all()))
                ->get()
                ->each
                ->delete();
        }
    }
}
