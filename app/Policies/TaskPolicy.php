<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Task $task): bool
    {
        if ($user->canManageTasks()) {
            return true;
        }

        return $task->assignments()
            ->whereNull('deleted_at')
            ->where('user_id', $user->id)
            ->exists();
    }

    public function create(User $user): bool
    {
        return $user->canManageTasks() && $user->is_active;
    }

    public function update(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return $user->canManageTasks() && $user->is_active;
    }

    public function restore(User $user, Task $task): bool
    {
        return $user->canManageTasks() && $user->is_active;
    }

    public function forceDelete(User $user, Task $task): bool
    {
        return $user->is_main_admin && $user->is_active;
    }
}
