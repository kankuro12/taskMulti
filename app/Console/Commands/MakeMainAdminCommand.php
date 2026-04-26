<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

#[Signature('make:admin {name?} {email?} {--password=}')]
#[Description('Create or promote the main admin user')]
class MakeMainAdminCommand extends Command
{
    public function handle(): int
    {
        $name = trim((string) ($this->argument('name') ?: $this->ask('Name')));
        $email = strtolower(trim((string) ($this->argument('email') ?: $this->ask('Email'))));
        $password = (string) ($this->option('password') ?: $this->secret('Password'));

        if ($name === '' || $email === '' || $password === '') {
            $this->error('Name, email, and password are required.');

            return self::INVALID;
        }

        $user = User::query()->firstOrNew(['email' => $email]);
        $user->name = $name;

        if (! $user->exists) {
            $user->password = Hash::make($password);
        }

        $user->is_main_admin = true;
        $user->can_manage_tasks = true;
        $user->is_active = true;
        $user->save();

        User::query()->whereKeyNot($user->id)->update(['is_main_admin' => false]);

        $this->info("Main admin ready: {$user->email}");

        return self::SUCCESS;
    }
}
