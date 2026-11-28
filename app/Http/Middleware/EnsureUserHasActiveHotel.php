<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasActiveHotel
{
    /**
     * Only active users that belong to an active hotel may use the hotel panel.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || ! $user->isActive() || ! $user->hasActiveHotel()) {
            $accountDeactivated = $user !== null && ! $user->isActive();

            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->with('error', __($accountDeactivated ? 'auth.account_deactivated_session' : 'auth.hotel_inactive_session'));
        }

        return $next($request);
    }
}
