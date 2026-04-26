<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $this->validatedFilters($request);

        return view('attendance.index', [
            'activeAttendanceRecord' => AttendanceRecord::query()
                ->whereBelongsTo($user)
                ->whereNull('clocked_out_at')
                ->latest('clocked_in_at')
                ->first(),
            'attendanceRecords' => AttendanceRecord::query()
                ->with('user')
                ->when(! $user->is_main_admin, function ($query) use ($user): void {
                    $query->whereBelongsTo($user);
                })
                ->when($user->is_main_admin && isset($filters['user_id']), function ($query) use ($filters): void {
                    $query->where('user_id', $filters['user_id']);
                })
                ->when(isset($filters['from']), function ($query) use ($filters): void {
                    $query->where('clocked_in_at', '>=', CarbonImmutable::parse($filters['from']));
                })
                ->when(isset($filters['to']), function ($query) use ($filters): void {
                    $query->where('clocked_in_at', '<=', CarbonImmutable::parse($filters['to']));
                })
                ->latest('clocked_in_at')
                ->limit(100)
                ->get(),
            'filters' => $filters,
            'user' => $user,
            'users' => $user->is_main_admin ? User::query()->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function clockIn(Request $request): RedirectResponse
    {
        $activeAttendanceRecordExists = AttendanceRecord::query()
            ->whereBelongsTo($request->user())
            ->whereNull('clocked_out_at')
            ->exists();

        if ($activeAttendanceRecordExists) {
            return back()->with('status', 'You are already logged in for attendance.');
        }

        AttendanceRecord::query()->create([
            'user_id' => $request->user()->id,
            'clocked_in_at' => now(),
        ]);

        return back()->with('status', 'Attendance login saved.');
    }

    public function clockOut(Request $request): RedirectResponse
    {
        $attendanceRecord = AttendanceRecord::query()
            ->whereBelongsTo($request->user())
            ->whereNull('clocked_out_at')
            ->latest('clocked_in_at')
            ->first();

        if (! $attendanceRecord) {
            return back()->with('status', 'No open attendance login found.');
        }

        $attendanceRecord->update([
            'clocked_out_at' => now(),
        ]);

        return back()->with('status', 'Attendance logout saved.');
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
