<?php

namespace App\Http\Controllers;

use App\Models\DeletedRecord;
use App\Models\Organization;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskChecklistItem;
use App\Models\TaskMedia;
use App\Models\TaskStatus;
use App\Models\User;
use App\Support\ReferenceDataCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SyncController extends Controller
{
    public function __construct(private readonly ReferenceDataCache $referenceDataCache) {}

    public function bootstrap(Request $request): JsonResponse
    {
        $user = $request->user();
        $tasks = $this->accessibleTasksQuery($user)->get();

        return response()->json([
            'cursor' => $this->currentCursor(),
            'current_user' => $this->serializeCurrentUser($user),
            'tasks' => $this->serializeTasks($tasks),
            'organizations' => $this->serializeOrganizations($this->referenceDataCache->organizations()),
            'statuses' => $this->serializeStatuses($this->referenceDataCache->statuses()),
            'users' => $this->serializeUsers(User::query()->where('is_active', true)->orderBy('name')->get()),
        ]);
    }

    public function pull(Request $request): JsonResponse
    {
        $user = $request->user();
        $since = CarbonImmutable::parse($request->string('since')->toString());
        $taskIds = collect();

        $taskIds = $taskIds->merge(
            $this->accessibleTasksQuery($user)
                ->where('tasks.updated_at', '>', $since)
                ->pluck('tasks.id'),
        );

        $taskIds = $taskIds->merge(
            TaskChecklistItem::query()
                ->where('updated_at', '>', $since)
                ->whereHas('task', fn (Builder $query) => $this->constrainAccessibleTasks($query, $user))
                ->pluck('task_id'),
        );

        $assignmentQuery = TaskAssignment::withTrashed()->where('updated_at', '>', $since);

        if (! $user->canManageTasks()) {
            $assignmentQuery->where('user_id', $user->id);
        }

        $taskIds = $taskIds->merge($assignmentQuery->pluck('task_id'));
        $taskIds = $taskIds->merge(
            TaskMedia::query()
                ->where('updated_at', '>', $since)
                ->whereHas('task', fn (Builder $query) => $this->constrainAccessibleTasks($query, $user))
                ->pluck('task_id'),
        );

        $tasks = $this->accessibleTasksQuery($user)
            ->whereIn('tasks.id', $taskIds->unique()->values())
            ->get();

        return response()->json([
            'cursor' => $this->currentCursor(),
            'tasks' => $this->serializeTasks($tasks),
            'organizations' => $this->serializeOrganizations(
                Organization::query()->where('is_active', true)->where('updated_at', '>', $since)->orderBy('name')->get(),
            ),
            'statuses' => $this->serializeStatuses(
                TaskStatus::query()->where('updated_at', '>', $since)->orderBy('sort_order')->get(),
            ),
            'users' => $this->serializeUsers(
                User::query()->where('updated_at', '>', $since)->orderBy('name')->get(),
            ),
            'tombstones' => $this->tombstones($user, $since),
        ]);
    }

    public function push(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'operations' => ['required', 'array'],
            'operations.*.entity' => ['required', 'string', 'in:task'],
            'operations.*.action' => ['required', 'string', 'in:upsert,delete'],
            'operations.*.payload' => ['nullable', 'array'],
            'operations.*.uuid' => ['nullable', 'uuid'],
            'operations.*.known_updated_at' => ['nullable', 'string'],
        ]);

        $user = $request->user();
        $updatedTaskIds = collect();
        $conflicts = [];

        foreach ($validated['operations'] as $operation) {
            DB::transaction(function () use ($operation, $user, $updatedTaskIds, &$conflicts): void {
                if ($operation['action'] === 'delete') {
                    $task = Task::query()->where('uuid', $operation['uuid'])->firstOrFail();
                    $this->authorize('delete', $task);
                    $task->delete();

                    return;
                }

                $payload = $operation['payload'] ?? [];
                $task = $this->upsertTask($user, $payload, $operation['known_updated_at'] ?? null, $conflicts);
                $updatedTaskIds->push($task->id);
            });
        }

        $tasks = $this->accessibleTasksQuery($user)
            ->whereIn('tasks.id', $updatedTaskIds->unique()->values())
            ->get();

        return response()->json([
            'cursor' => $this->currentCursor(),
            'tasks' => $this->serializeTasks($tasks),
            'organizations' => $this->serializeOrganizations($this->referenceDataCache->organizations()),
            'statuses' => $this->serializeStatuses($this->referenceDataCache->statuses()),
            'users' => $this->serializeUsers(User::query()->where('is_active', true)->orderBy('name')->get()),
            'conflicts' => $conflicts,
        ]);
    }

    private function upsertTask(User $user, array $payload, ?string $knownUpdatedAt, array &$conflicts): Task
    {
        $task = isset($payload['uuid'])
            ? Task::query()->where('uuid', $payload['uuid'])->first()
            : null;

        if ($task) {
            $this->authorize('update', $task);
        } else {
            abort_unless($user->canManageTasks(), 403);
        }

        if ($task && $knownUpdatedAt && $task->updated_at?->gt(CarbonImmutable::parse($knownUpdatedAt))) {
            $conflicts[] = [
                'uuid' => $task->uuid,
                'server_updated_at' => $task->updated_at?->toIso8601String(),
            ];
        }

        if (! $task) {
            $organization = $this->resolveOrganizationFromPayload($payload);
            $status = $this->resolveStatusFromPayload($payload);

            $task = Task::query()->create([
                'organization_id' => $organization->id,
                'status_id' => $status->id,
                'title' => $payload['title'],
                'description' => $payload['description'] ?? null,
                'deadline_at' => ! empty($payload['deadline_at']) ? CarbonImmutable::parse($payload['deadline_at']) : null,
                'created_by' => $user->id,
                'updated_by' => $user->id,
                'uuid' => $payload['uuid'] ?? (string) Str::uuid(),
            ]);
        } elseif ($user->canManageTasks()) {
            $organization = $this->resolveOrganizationFromPayload($payload, $task->organization_id);
            $status = $this->resolveStatusFromPayload($payload, $task->status_id);

            $task->update([
                'organization_id' => $organization->id,
                'status_id' => $status->id,
                'title' => $payload['title'] ?? $task->title,
                'description' => $payload['description'] ?? $task->description,
                'deadline_at' => array_key_exists('deadline_at', $payload)
                    ? (! empty($payload['deadline_at']) ? CarbonImmutable::parse($payload['deadline_at']) : null)
                    : $task->deadline_at,
                'updated_by' => $user->id,
            ]);
        } else {
            if (isset($payload['status_uuid'])) {
                $status = $this->resolveStatusFromPayload($payload, $task->status_id);
                $task->update([
                    'status_id' => $status->id,
                    'updated_by' => $user->id,
                ]);
            }
        }

        if (! empty($payload['finish_all'])) {
            $task->checklistItems()->update([
                'is_completed' => true,
                'completed_at' => now(),
                'completed_by' => $user->id,
            ]);
        }

        if (array_key_exists('checklist', $payload)) {
            $this->syncChecklist($task, $payload['checklist'] ?? [], $user, ! $user->canManageTasks());
        }

        if ($user->canManageTasks() && array_key_exists('assignee_ids', $payload)) {
            $this->syncAssignments($task, $payload['assignee_ids'] ?? [], $user->id);
        }

        return $task->fresh(['organization', 'status', 'assignees', 'checklistItems']);
    }

    private function resolveOrganizationFromPayload(array $payload, ?int $fallbackId = null): Organization
    {
        if (! empty($payload['organization_uuid'])) {
            return Organization::query()->where('uuid', $payload['organization_uuid'])->firstOrFail();
        }

        if (! empty($payload['organization_name'])) {
            $organization = Organization::query()->firstOrCreate(
                ['name' => $payload['organization_name']],
                ['slug' => Str::slug($payload['organization_name']), 'is_active' => true],
            );

            if ($organization->wasRecentlyCreated) {
                $this->referenceDataCache->forgetOrganizations();
            }

            return $organization;
        }

        return Organization::query()->findOrFail($fallbackId);
    }

    private function resolveStatusFromPayload(array $payload, ?int $fallbackId = null): TaskStatus
    {
        if (! empty($payload['status_uuid'])) {
            return TaskStatus::query()->where('uuid', $payload['status_uuid'])->firstOrFail();
        }

        if ($fallbackId) {
            return TaskStatus::query()->findOrFail($fallbackId);
        }

        return TaskStatus::query()->where('is_default', true)->firstOrFail();
    }

    private function syncAssignments(Task $task, array $assigneeIds, int $actorId): void
    {
        $assigneeIds = collect($assigneeIds)->map(fn ($id) => (int) $id)->unique()->values();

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

    private function syncChecklist(Task $task, array $items, User $user, bool $restrictToExisting): void
    {
        $seenIds = collect();

        foreach ($items as $index => $item) {
            $checklistItem = ! empty($item['uuid'])
                ? TaskChecklistItem::withTrashed()->where('task_id', $task->id)->where('uuid', $item['uuid'])->first()
                : null;

            if ($restrictToExisting && ! $checklistItem) {
                continue;
            }

            if (! $checklistItem) {
                $checklistItem = new TaskChecklistItem([
                    'task_id' => $task->id,
                    'uuid' => $item['uuid'] ?? (string) Str::uuid(),
                ]);
            }

            $checklistItem->title = $item['title'];
            $checklistItem->sort_order = $item['sort_order'] ?? $index;
            $checklistItem->is_completed = (bool) ($item['is_completed'] ?? false);
            $checklistItem->completed_at = $checklistItem->is_completed ? now() : null;
            $checklistItem->completed_by = $checklistItem->is_completed ? $user->id : null;
            $checklistItem->deleted_at = null;
            $checklistItem->save();

            $seenIds->push($checklistItem->id);
        }

        if (! $restrictToExisting) {
            TaskChecklistItem::query()
                ->where('task_id', $task->id)
                ->when($seenIds->isNotEmpty(), fn (Builder $query) => $query->whereNotIn('id', $seenIds->all()))
                ->get()
                ->each
                ->delete();
        }
    }

    private function accessibleTasksQuery(User $user): Builder
    {
        return Task::query()
            ->with([
                'organization',
                'status',
                'assignees',
                'checklistItems' => fn ($query) => $query->whereNull('deleted_at')->orderBy('sort_order'),
                'assignments' => fn ($query) => $query->whereNull('deleted_at'),
                'mediaItems',
            ])
            ->whereNull('tasks.deleted_at')
            ->tap(fn (Builder $query) => $this->constrainAccessibleTasks($query, $user))
            ->orderByDesc('tasks.updated_at');
    }

    private function constrainAccessibleTasks(Builder $query, User $user): Builder
    {
        if ($user->canManageTasks()) {
            return $query;
        }

        return $query->whereHas('assignments', function (Builder $assignmentQuery) use ($user): void {
            $assignmentQuery->whereNull('deleted_at')->where('user_id', $user->id);
        });
    }

    private function serializeTasks(Collection $tasks): array
    {
        return $tasks->map(function (Task $task): array {
            return [
                'uuid' => $task->uuid,
                'title' => $task->title,
                'description' => $task->description,
                'deadline_at' => optional($task->deadline_at)->toIso8601String(),
                'organization_uuid' => $task->organization?->uuid,
                'organization_name' => $task->organization?->name,
                'status_uuid' => $task->status?->uuid,
                'status_name' => $task->status?->name,
                'created_by' => $task->created_by,
                'updated_by' => $task->updated_by,
                'assignee_ids' => $task->assignees->pluck('id')->values()->all(),
                'checklist' => $task->checklistItems->map(fn (TaskChecklistItem $item): array => [
                    'uuid' => $item->uuid,
                    'title' => $item->title,
                    'sort_order' => $item->sort_order,
                    'is_completed' => $item->is_completed,
                    'completed_at' => optional($item->completed_at)->toIso8601String(),
                    'completed_by' => $item->completed_by,
                    'updated_at' => optional($item->updated_at)->toIso8601String(),
                ])->values()->all(),
                'media' => $task->mediaItems->map(fn (TaskMedia $media): array => [
                    'uuid' => $media->uuid,
                    'media_type' => $media->media_type,
                    'mime_type' => $media->mime_type,
                    'size' => $media->size,
                    'original_name' => $media->original_name,
                    'url' => Storage::disk($media->disk)->url($media->path),
                    'updated_at' => optional($media->updated_at)->toIso8601String(),
                ])->values()->all(),
                'updated_at' => optional($task->updated_at)->toIso8601String(),
                'created_at' => optional($task->created_at)->toIso8601String(),
            ];
        })->values()->all();
    }

    private function serializeOrganizations(Collection|array $organizations): array
    {
        return collect($organizations)->map(fn (Organization|array $organization): array => [
            'uuid' => is_array($organization) ? $organization['uuid'] : $organization->uuid,
            'name' => is_array($organization) ? $organization['name'] : $organization->name,
            'slug' => is_array($organization) ? $organization['slug'] : $organization->slug,
            'is_active' => is_array($organization) ? $organization['is_active'] : $organization->is_active,
            'updated_at' => is_array($organization)
                ? $this->formatTimestamp($organization['updated_at'] ?? null)
                : optional($organization->updated_at)->toIso8601String(),
        ])->values()->all();
    }

    private function serializeStatuses(Collection|array $statuses): array
    {
        return collect($statuses)->map(fn (TaskStatus|array $status): array => [
            'uuid' => is_array($status) ? $status['uuid'] : $status->uuid,
            'name' => is_array($status) ? $status['name'] : $status->name,
            'slug' => is_array($status) ? $status['slug'] : $status->slug,
            'color' => is_array($status) ? $status['color'] : $status->color,
            'sort_order' => is_array($status) ? $status['sort_order'] : $status->sort_order,
            'is_default' => is_array($status) ? $status['is_default'] : $status->is_default,
            'is_active' => is_array($status) ? $status['is_active'] : $status->is_active,
            'updated_at' => is_array($status)
                ? $this->formatTimestamp($status['updated_at'] ?? null)
                : optional($status->updated_at)->toIso8601String(),
        ])->values()->all();
    }

    private function formatTimestamp(string|\Carbon\Carbon|\Carbon\CarbonImmutable|\DateTimeInterface|null $value): ?string
    {
        if (! $value) {
            return null;
        }

        return $value instanceof \DateTimeInterface
            ? $value->toIso8601String()
            : (is_string($value) ? $value : null);
    }

    private function serializeUsers(Collection $users): array
    {
        return $users->map(fn (User $user): array => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'can_manage_tasks' => $user->canManageTasks(),
            'is_active' => $user->is_active,
            'updated_at' => optional($user->updated_at)->toIso8601String(),
        ])->values()->all();
    }

    private function serializeCurrentUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_main_admin' => $user->is_main_admin,
            'can_manage_tasks' => $user->canManageTasks(),
        ];
    }

    private function tombstones(User $user, CarbonImmutable $since): array
    {
        $tombstones = DeletedRecord::query()
            ->where('deleted_at', '>', $since)
            ->get()
            ->map(fn (DeletedRecord $record): array => [
                'entity' => class_basename($record->model_type),
                'uuid' => $record->record_uuid,
                'deleted_at' => optional($record->deleted_at)->toIso8601String(),
            ]);

        if (! $user->canManageTasks()) {
            $lostTaskIds = TaskAssignment::withTrashed()
                ->where('user_id', $user->id)
                ->where('updated_at', '>', $since)
                ->whereNotNull('deleted_at')
                ->pluck('task_id');

            $lostTasks = Task::withTrashed()
                ->whereIn('id', $lostTaskIds)
                ->get()
                ->filter(function (Task $task) use ($user): bool {
                    return ! $task->assignments()
                        ->whereNull('deleted_at')
                        ->where('user_id', $user->id)
                        ->exists();
                })
                ->map(fn (Task $task): array => [
                    'entity' => 'Task',
                    'uuid' => $task->uuid,
                    'deleted_at' => optional($task->updated_at)->toIso8601String(),
                ]);

            $tombstones = $tombstones->merge($lostTasks);
        }

        return $tombstones->unique(fn (array $item): string => $item['entity'].'-'.$item['uuid'])->values()->all();
    }

    private function currentCursor(): string
    {
        return now()->toIso8601String();
    }
}
