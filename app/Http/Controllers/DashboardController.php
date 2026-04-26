<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Support\ReferenceDataCache;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, ReferenceDataCache $referenceDataCache): View
    {
        $user = $request->user();
        $taskQuery = Task::query();

        if (! $user->canManageTasks()) {
            $taskQuery->whereHas('assignments', function ($query) use ($user): void {
                $query->whereNull('deleted_at')->where('user_id', $user->id);
            });
        }

        return view('dashboard.index', [
            'user' => $user,
            'taskCount' => (clone $taskQuery)->count(),
            'statusCount' => $referenceDataCache->statuses()->where('is_active', true)->count(),
        ]);
    }
}
