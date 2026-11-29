<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use App\Services\Ai\PortalGuideService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The portal guide is read from disk once per request (or queued job).
        $this->app->scoped(PortalGuideService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Every permission of the role matrix is a gate named after it, e.g. `can:manage_team`.
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user): bool => $user->role?->can($permission) === true);
        }
    }
}
