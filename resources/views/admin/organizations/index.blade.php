@extends('layouts.app')

@section('content')
    <div class="shell-panel p-4 mb-4">
        <h1 class="h3 mb-3">Organizations</h1>
        <form method="POST" action="{{ route('admin.organizations.store') }}" class="row g-3">
            @csrf
            <div class="col-lg-5"><input class="form-control" name="name" placeholder="Organization name" required></div>
            <div class="col-lg-2">
                <div class="form-check mt-2"><input class="form-check-input" name="is_active" type="checkbox" value="1" checked> <label class="form-check-label">Active</label></div>
            </div>
            <div class="col-lg-2"><button class="btn btn-primary" type="submit">Add</button></div>
        </form>
    </div>

    <div class="shell-panel p-4">
        <table class="table admin-table">
            <thead>
                    <tr>
                        <th>Name</th>
                        <th>Slug</th>
                        <th>Status</th>
                        <th>Update</th>
                        <th>Delete</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($organizations as $organization)
                    <tr>
                        <td>{{ $organization->name }}</td>
                        <td>{{ $organization->slug }}</td>
                        <td>{{ $organization->is_active ? 'Active' : 'Inactive' }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.organizations.update', $organization) }}" class="row g-2">
                                @csrf
                                @method('PUT')
                                <div class="col-lg-4"><input class="form-control form-control-sm" name="name" value="{{ $organization->name }}" required></div>
                                <div class="col-lg-2"><div class="form-check mt-1"><input class="form-check-input" name="is_active" type="checkbox" value="1" {{ $organization->is_active ? 'checked' : '' }}> <label class="form-check-label">Active</label></div></div>
                                <div class="col-lg-2 d-flex gap-2">
                                    <button class="btn btn-sm btn-outline-primary" type="submit">Save</button>
                                </div>
                            </form>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('admin.organizations.destroy', $organization) }}">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
