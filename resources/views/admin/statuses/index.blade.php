@extends('layouts.app')

@section('content')
    <div class="shell-panel p-4 mb-4">
        <h1 class="h3 mb-3">Task statuses</h1>
        <form method="POST" action="{{ route('admin.statuses.store') }}" class="row g-3">
            @csrf
            <div class="col-lg-3"><input class="form-control" name="name" placeholder="Status name" required></div>
            <div class="col-lg-2">
                <select class="form-select" name="color">
                    @foreach (['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'dark'] as $color)
                        <option value="{{ $color }}">{{ ucfirst($color) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-2"><input class="form-control" name="sort_order" type="number" value="0" min="0" required></div>
            <div class="col-lg-2">
                <div class="form-check mt-2"><input class="form-check-input" name="is_default" type="checkbox" value="1"> <label class="form-check-label">Default</label></div>
            </div>
            <div class="col-lg-2">
                <div class="form-check mt-2"><input class="form-check-input" name="is_active" type="checkbox" value="1" checked> <label class="form-check-label">Active</label></div>
            </div>
            <div class="col-lg-1"><button class="btn btn-primary w-100" type="submit">Add</button></div>
        </form>
    </div>

    <div class="shell-panel p-4">
        <table class="table admin-table">
            <thead>
                    <tr>
                        <th>Name</th>
                        <th>Color</th>
                        <th>Order</th>
                        <th>State</th>
                        <th>Update</th>
                        <th>Delete</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($statuses as $status)
                    <tr>
                        <td>{{ $status->name }}</td>
                        <td><span class="badge text-bg-{{ $status->color }}">{{ $status->color }}</span></td>
                        <td>{{ $status->sort_order }}</td>
                        <td>{{ $status->is_default ? 'Default' : 'Regular' }} / {{ $status->is_active ? 'Active' : 'Inactive' }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.statuses.update', $status) }}" class="row g-2">
                                @csrf
                                @method('PUT')
                                <div class="col-lg-3"><input class="form-control form-control-sm" name="name" value="{{ $status->name }}" required></div>
                                <div class="col-lg-2">
                                    <select class="form-select form-select-sm" name="color">
                                        @foreach (['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'dark'] as $color)
                                            <option value="{{ $color }}" @selected($status->color === $color)>{{ ucfirst($color) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-lg-2"><input class="form-control form-control-sm" name="sort_order" type="number" value="{{ $status->sort_order }}" min="0" required></div>
                                <div class="col-lg-2"><div class="form-check mt-1"><input class="form-check-input" name="is_default" type="checkbox" value="1" {{ $status->is_default ? 'checked' : '' }}> <label class="form-check-label">Default</label></div></div>
                                <div class="col-lg-2"><div class="form-check mt-1"><input class="form-check-input" name="is_active" type="checkbox" value="1" {{ $status->is_active ? 'checked' : '' }}> <label class="form-check-label">Active</label></div></div>
                                <div class="col-lg-1 d-flex gap-2">
                                    <button class="btn btn-sm btn-outline-primary" type="submit">Save</button>
                                </div>
                            </form>
                        </td>
                        <td>
                            @unless ($status->is_default)
                                <form method="POST" action="{{ route('admin.statuses.destroy', $status) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
