@extends('layouts.app')

@section('content')
    <div class="shell-panel p-3 p-lg-4 mb-4">
        <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 mb-3">
            <div>
                <div class="small text-uppercase text-muted">Server timestamped</div>
                <h1 class="h3 mb-0">Work logs</h1>
            </div>
            <div class="small text-muted">Server time: {{ now()->format('M j, Y g:i A') }}</div>
        </div>

        <form method="POST" action="{{ route('work-logs.store') }}" class="row g-3 align-items-end">
            @csrf
            <div class="col-lg-10">
                <label class="form-label" for="workSummary">Work done</label>
                <textarea
                    class="form-control"
                    id="workSummary"
                    name="work_summary"
                    rows="2"
                    placeholder="Write completed work"
                    required
                >{{ old('work_summary') }}</textarea>
            </div>
            <div class="col-lg-2">
                <button class="btn btn-primary w-100" type="submit">Save log</button>
            </div>
        </form>
    </div>

    <div class="shell-panel p-3 p-lg-4">
        <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 mb-3">
            <h2 class="h5 mb-0">{{ $user->is_main_admin ? 'All work logs' : 'My work logs' }}</h2>
            <div class="small text-muted">{{ $workLogs->count() }} shown</div>
        </div>

        <form method="GET" action="{{ route('work-logs.index') }}" class="row g-3 align-items-end mb-4">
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
                    <a class="btn btn-outline-secondary flex-fill" href="{{ route('work-logs.index') }}">Reset</a>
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
                        <th>Server time</th>
                        <th>Work done</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($workLogs as $workLog)
                        <tr>
                            @if ($user->is_main_admin)
                                <td class="text-nowrap">{{ $workLog->user->name }}</td>
                            @endif
                            <td class="text-nowrap">{{ $workLog->logged_at->format('M j, Y g:i A') }}</td>
                            <td>{{ $workLog->work_summary }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $user->is_main_admin ? 3 : 2 }}" class="text-muted">No work logs found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
