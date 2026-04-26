<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWorkLogRequest;
use App\Models\User;
use App\Models\WorkLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkLogController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $this->validatedFilters($request);

        $workLogs = WorkLog::query()
            ->with('user')
            ->when(! $user->is_main_admin, function ($query) use ($user): void {
                $query->whereBelongsTo($user);
            })
            ->when($user->is_main_admin && isset($filters['user_id']), function ($query) use ($filters): void {
                $query->where('user_id', $filters['user_id']);
            })
            ->when(isset($filters['from']), function ($query) use ($filters): void {
                $query->where('logged_at', '>=', CarbonImmutable::parse($filters['from']));
            })
            ->when(isset($filters['to']), function ($query) use ($filters): void {
                $query->where('logged_at', '<=', CarbonImmutable::parse($filters['to']));
            })
            ->latest('logged_at')
            ->limit(100)
            ->get();

        return view('work-logs.index', [
            'filters' => $filters,
            'user' => $user,
            'users' => $user->is_main_admin ? User::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'workLogs' => $workLogs,
        ]);
    }

    public function store(StoreWorkLogRequest $request): RedirectResponse
    {
        WorkLog::query()->create([
            'user_id' => $request->user()->id,
            'logged_at' => now(),
            'work_summary' => $request->validated('work_summary'),
        ]);

        return redirect()->route('work-logs.index')->with('status', 'Work log saved.');
    }

    /**
     * @return array{from?: string, to?: string, user_id?: int}
     */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'user_id' => ['nullable', 'integer', Rule::exists((new User)->getTable(), 'id')],
        ]);
    }
}
