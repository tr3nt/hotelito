<?php

declare(strict_types=1);

namespace App\Http\Middleware;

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
            ],
        ];
    }

    /**
     * @return array{user: array<string, mixed>|null, hotel: array<string, mixed>|null}
     */
    private function authContext(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            return ['user' => null, 'hotel' => null];
        }

        $hotel = $user->hotel;

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'role_label' => $user->role->label(),
            ],
            'hotel' => $hotel === null ? null : [
                'id' => $hotel->id,
                'name' => $hotel->name,
                'city' => $hotel->city,
                'state' => $hotel->state,
                'currency' => $hotel->currency,
                'timezone' => $hotel->timezone,
            ],
        ];
    }
}
