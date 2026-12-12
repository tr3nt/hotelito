<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Models\Space;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared with every page.
     * Only whitelisted, non-sensitive attributes are exposed.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'app' => [
                'name' => config('app.name'),
            ],
            'auth' => fn () => $this->authContext($request),
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                // The plain public API key, shown once right after it is generated.
                'public_api_key' => $request->session()->get('public_api_key'),
            ],
        ];
    }

    /**
     * @return array{user: array<string, mixed>|null, hotel: array<string, mixed>|null, can: array<string, bool>}
     */
    private function authContext(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            return ['user' => null, 'hotel' => null, 'can' => []];
        }

        $hotel = $user->hotel;

        // One boolean per permission, so Vue can hide what the user is not allowed to do.
        $can = [];

        foreach (Permission::cases() as $permission) {
            $can[$permission->value] = $user->can($permission->value);
        }

        return [
            'can' => $can,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->value,
                'role_label' => $user->role?->label(),
                'is_superadmin' => $user->isSuperadmin(),
            ],
            'hotel' => $hotel === null ? null : [
                'id' => $hotel->id,
                'name' => $hotel->name,
                'city' => $hotel->city,
                'state' => $hotel->state,
                'currency' => $hotel->currency,
                'timezone' => $hotel->timezone,
                'check_in_time' => $hotel->check_in_time,
                'check_out_time' => $hotel->check_out_time,
                'logo_url' => $hotel->logo_url,
                // Events only show up once the hotel has registered a space to rent.
                'has_spaces' => $hotel->spaces()->exists(),
            ],
        ];
    }
}
