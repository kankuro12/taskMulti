@extends('layouts.app')

@section('content')
    <div class="shell-panel p-4 mb-4">
        <h1 class="h3 mb-3">Users</h1>
        <form method="POST" action="{{ route('admin.users.store') }}" class="row g-3">
            @csrf
            <div class="col-lg-3"><input class="form-control" name="name" placeholder="Name" required></div>
            <div class="col-lg-3"><input class="form-control" name="email" type="email" placeholder="Email" required></div>
            <div class="col-lg-2"><input class="form-control" name="password" type="password" placeholder="Password" required></div>
            <div class="col-lg-2">
                <div class="form-check mt-2">
                    <input class="form-check-input" id="can_manage_tasks" name="can_manage_tasks" type="checkbox" value="1">
                    <label class="form-check-label" for="can_manage_tasks">Task manager</label>
                </div>
            </div>
            <div class="col-lg-1">
                <div class="form-check mt-2">
                    <input class="form-check-input" id="is_active" name="is_active" type="checkbox" value="1" checked>
                    <label class="form-check-label" for="is_active">Active</label>
                </div>
            </div>
            <div class="col-lg-1"><button class="btn btn-primary w-100" type="submit">Add</button></div>
        </form>
    </div>

    <div class="admin-user-grid">
        @foreach ($users as $user)
            <div class="user-card p-3 p-lg-4">
                <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                    <div>
                        <h2 class="h5 mb-1">{{ $user->name }}</h2>
                        <div class="text-muted small">{{ $user->email }}</div>
                    </div>
                    <div class="d-flex flex-column align-items-end gap-2">
                        <span class="badge rounded-pill {{ $user->is_main_admin ? 'text-bg-dark' : ($user->can_manage_tasks ? 'text-bg-primary' : 'text-bg-secondary') }}">
                            {{ $user->is_main_admin ? 'Main admin' : ($user->can_manage_tasks ? 'Manager' : 'User') }}
                        </span>
                        <span class="badge rounded-pill {{ $user->is_active ? 'text-bg-success' : 'text-bg-warning' }}">
                            {{ $user->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.users.update', $user) }}" class="row g-3">
                    @csrf
                    @method('PUT')
                    <div class="col-12">
                        <label class="form-label" for="user-{{ $user->id }}-name">Name</label>
                        <input class="form-control form-control-sm" id="user-{{ $user->id }}-name" name="name" value="{{ $user->name }}" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="user-{{ $user->id }}-email">Email</label>
                        <input class="form-control form-control-sm" id="user-{{ $user->id }}-email" name="email" type="email" value="{{ $user->email }}" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="user-{{ $user->id }}-password">New password</label>
                        <input class="form-control form-control-sm" id="user-{{ $user->id }}-password" name="password" type="password" placeholder="Leave blank to keep current">
                    </div>
                    <div class="col-sm-6">
                        <div class="form-check">
                            <input class="form-check-input" id="user-{{ $user->id }}-manager" name="can_manage_tasks" type="checkbox" value="1" {{ $user->can_manage_tasks || $user->is_main_admin ? 'checked' : '' }} {{ $user->is_main_admin ? 'disabled' : '' }}>
                            <label class="form-check-label" for="user-{{ $user->id }}-manager">Manager</label>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-check">
                            <input class="form-check-input" id="user-{{ $user->id }}-active" name="is_active" type="checkbox" value="1" {{ $user->is_active ? 'checked' : '' }} {{ $user->is_main_admin ? 'disabled' : '' }}>
                            <label class="form-check-label" for="user-{{ $user->id }}-active">Active</label>
                        </div>
                    </div>
                    <div class="col-12 d-flex justify-content-between gap-2 pt-2">
                        <button class="btn btn-sm btn-outline-primary" type="submit">Save</button>
                        @unless ($user->is_main_admin)
                            <button class="btn btn-sm btn-outline-danger" form="delete-user-{{ $user->id }}" type="submit">Delete</button>
                        @endunless
                    </div>
                </form>

                @unless ($user->is_main_admin)
                    <form method="POST" action="{{ route('admin.users.destroy', $user) }}" id="delete-user-{{ $user->id }}">
                        @csrf
                        @method('DELETE')
                    </form>
                @endunless
            </div>
        @endforeach
    </div>
@endsection
