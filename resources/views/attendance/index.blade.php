@extends('layouts.app')

@section('content')
    <div class="shell-panel p-3 p-lg-4 mb-4">
        <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 mb-3">
            <div>
                <div class="small text-uppercase text-muted">Server timestamped</div>
                <h1 class="h3 mb-0">Attendance</h1>
            </div>
            <div class="small text-muted">Server time: {{ now()->format('M j, Y g:i A') }}</div>
        </div>

        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
            <div>
                <div class="fw-semibold">{{ $activeAttendanceRecord ? 'Logged in' : 'Not logged in' }}</div>
                <div class="small text-muted">
                    @if ($activeAttendanceRecord)
                        Since {{ $activeAttendanceRecord->clocked_in_at->format('M j, Y g:i A') }}
                    @else
                        Press login to start attendance.
                    @endif
                </div>
            </div>
            <div class="d-flex gap-2">
                <form method="POST" action="{{ route('attendance.clock-in') }}">
                    @csrf
                    <button class="btn btn-primary" type="submit" @disabled($activeAttendanceRecord !== null)>Login</button>
                </form>
                <form method="POST" action="{{ route('attendance.clock-out') }}">
                    @csrf
                    <button class="btn btn-outline-primary" type="submit" @disabled($activeAttendanceRecord === null)>Logout</button>
                </form>
            </div>
        </div>
    </div>

    <div class="shell-panel p-3 p-lg-4">
        <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 mb-3">
            <h2 class="h5 mb-0">{{ $user->is_main_admin ? 'All attendance' : 'My attendance' }}</h2>
            <div class="small text-muted">{{ $attendanceRecords->count() }} shown</div>
        </div>

        <form method="GET" action="{{ route('attendance.index') }}" class="row g-3 align-items-end mb-4">
            <div class="col-lg-3">
                <label class="form-label" for="fromFilter">From</label>
                <input class="form-control" id="fromFilter" name="from" type="datetime-local" value="{{ $filters['from'] ?? '' }}">
            </div>
            <div class="col-lg-3">
                <label class="form-label" for="toFilter">To</label>
                <input class="form-control" id="toFilter" name="to" type="datetime-local" value="{{ $filters['to'] ?? '' }}">
            </div>
            @if ($user->is_main_admin)
                <div class="col-lg-3">
                    <label class="form-label" for="userFilter">User</label>
                    <select class="form-select" id="userFilter" name="user_id">
                        <option value="">All users</option>
                        @foreach ($users as $filterUser)
                            <option value="{{ $filterUser->id }}" @selected((string) ($filters['user_id'] ?? '') === (string) $filterUser->id)>{{ $filterUser->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-lg-3">
                <div class="d-flex gap-2">
                    <button class="btn btn-outline-primary flex-fill" type="submit">Filter</button>
                    <a class="btn btn-outline-secondary flex-fill" href="{{ route('attendance.index') }}">Reset</a>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 attendance-table">
                <thead>
                    <tr>
                        @if ($user->is_main_admin)
                            <th>User</th>
                        @endif
                        <th>Login time</th>
                        <th>Logout time</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($attendanceRecords as $attendanceRecord)
                        <tr>
                            @if ($user->is_main_admin)
                                <td class="text-nowrap">{{ $attendanceRecord->user->name }}</td>
                            @endif
                            <td class="text-nowrap">{{ $attendanceRecord->clocked_in_at->format('M j, Y g:i A') }}</td>
                            <td class="text-nowrap">{{ $attendanceRecord->clocked_out_at?->format('M j, Y g:i A') ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $user->is_main_admin ? 3 : 2 }}" class="text-muted">No attendance records found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
