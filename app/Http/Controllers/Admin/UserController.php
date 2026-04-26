<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('admin.users.index', [
            'users' => User::query()->latest()->get(),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        User::query()->create([
            ...$request->safe()->except(['password']),
            'password' => Hash::make($request->string('password')->toString()),
            'can_manage_tasks' => $request->boolean('can_manage_tasks'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('status', 'User created.');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $user->fill([
            ...$request->safe()->except(['password']),
            'can_manage_tasks' => $user->is_main_admin ? true : $request->boolean('can_manage_tasks'),
            'is_active' => $user->is_main_admin ? true : $request->boolean('is_active', true),
        ]);

        if ($request->filled('password')) {
            $user->password = Hash::make($request->string('password')->toString());
        }

        $user->save();

        return back()->with('status', 'User updated.');
    }

    public function destroy(User $user): RedirectResponse
    {
        abort_if($user->is_main_admin, 403);

        $user->delete();

        return back()->with('status', 'User deleted.');
    }
}
