<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use App\Services\Ai\PortalGuideService;
use App\Services\PublicApi\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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

        // The hotel of a public API request; it lives as long as one request.
        $this->app->scoped(TenantContext::class);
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

        $this->configurePublicApiRateLimiting();
    }

    /**
     * Public API limits per hotel and IP: reading is generous, creating bookings is strict against spam.
     */
    private function configurePublicApiRateLimiting(): void
    {
        $limit = fn (int $perMinute) => fn (Request $request): Limit => Limit::perMinute($perMinute)
            ->by(($request->attributes->get('hotel')?->id ?? 'unknown').'|'.$request->ip())
            ->response(fn (Request $request, array $headers) => response()->json(['message' => __('public-api.too_many_requests')], 429, $headers));

        RateLimiter::for('public-api-read', $limit(60));
        RateLimiter::for('public-api-write', $limit(5));
    }
}
