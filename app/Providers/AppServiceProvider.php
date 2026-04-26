<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::shouldBeStrict(! app()->isProduction());

        Gate::define('manage-admin', fn (User $user): bool => $user->is_main_admin && $user->is_active);
        Gate::define('manage-tasks', fn (User $user): bool => $user->canManageTasks() && $user->is_active);

        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)->by(
            $request->string('email')->toString().$request->ip()
        ));
    }
}
