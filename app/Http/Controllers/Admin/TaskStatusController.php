<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTaskStatusRequest;
use App\Http\Requests\UpdateTaskStatusRequest;
use App\Models\TaskStatus;
use App\Support\ReferenceDataCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TaskStatusController extends Controller
{
    public function index(): View
    {
        return view('admin.statuses.index', [
            'statuses' => TaskStatus::query()->orderBy('sort_order')->get(),
        ]);
    }

    public function store(StoreTaskStatusRequest $request, ReferenceDataCache $referenceDataCache): RedirectResponse
    {
        $validated = $request->validated();

        if ($request->boolean('is_default')) {
            TaskStatus::query()->update(['is_default' => false]);
        }

        TaskStatus::query()->create([
            'name' => $validated['name'],
            'slug' => $this->uniqueSlug($validated['name']),
            'color' => $validated['color'],
            'sort_order' => $validated['sort_order'],
            'is_default' => $request->boolean('is_default'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $referenceDataCache->forgetStatuses();

        return back()->with('status', 'Status created.');
    }

    public function update(UpdateTaskStatusRequest $request, TaskStatus $status, ReferenceDataCache $referenceDataCache): RedirectResponse
    {
        if ($request->boolean('is_default')) {
            TaskStatus::query()->whereKeyNot($status->id)->update(['is_default' => false]);
        }

        $status->update([
            'name' => $request->validated('name'),
            'slug' => $this->uniqueSlug($request->validated('name'), $status->id),
            'color' => $request->validated('color'),
            'sort_order' => $request->validated('sort_order'),
            'is_default' => $request->boolean('is_default'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        if (! TaskStatus::query()->where('is_default', true)->exists()) {
            TaskStatus::query()->orderBy('sort_order')->first()?->update(['is_default' => true]);
        }

        $referenceDataCache->forgetStatuses();

        return back()->with('status', 'Status updated.');
    }

    public function destroy(TaskStatus $status, ReferenceDataCache $referenceDataCache): RedirectResponse
    {
        abort_if($status->is_default, 422, 'Default status cannot be deleted.');

        $status->delete();
        $referenceDataCache->forgetStatuses();

        return back()->with('status', 'Status deleted.');
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $counter = 2;

        while (
            TaskStatus::query()
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->where('slug', $slug)
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
