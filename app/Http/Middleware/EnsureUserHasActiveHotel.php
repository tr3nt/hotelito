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

        if ($user === null || ! $user->isActive()) {
            return $this->signOut($request, $user === null ? 'auth.hotel_inactive_session' : 'auth.account_deactivated_session');
        }

        // Platform staff have no hotel: send them to their own panel instead of closing the session.
        if ($user->isSuperadmin()) {
            return redirect()->route('admin.dashboard');
        }

        if (! $user->hasActiveHotel()) {
            return $this->signOut($request, 'auth.hotel_inactive_session');
        }

        return $next($request);
    }

    private function signOut(Request $request, string $messageKey): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('login')
            ->with('error', __($messageKey));
    }
}
