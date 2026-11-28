<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AttemptLogin
{
    private const MAX_ATTEMPTS = 5;

    /**
     * Authenticate a hotel user and start a fresh session.
     *
     * @throws ValidationException When credentials fail, the account or the hotel is inactive or the user is throttled.
     */
    public function handle(Request $request, string $email, string $password, bool $remember): User
    {
        $throttleKey = Str::transliterate(Str::lower($email).'|'.$request->ip());

        $this->ensureIsNotRateLimited($request, $throttleKey);

        $guard = Auth::guard('web');

        if (! $guard->validate(['email' => $email, 'password' => $password])) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        /** @var User $user */
        $user = $guard->getLastAttempted();

        if (! $user->isActive()) {
            throw ValidationException::withMessages([
                'email' => __('auth.account_deactivated'),
            ]);
        }

        // Platform superadmins have no hotel; everybody else needs an active one.
        if (! $user->isSuperadmin() && ! $user->hasActiveHotel()) {
            throw ValidationException::withMessages([
                'email' => __('auth.hotel_inactive'),
            ]);
        }

        RateLimiter::clear($throttleKey);

        $guard->login($user, $remember);
        $request->session()->regenerate();

        return $user;
    }

    private function ensureIsNotRateLimited(Request $request, string $throttleKey): void
    {
        if (! RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($request));

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($throttleKey)]),
        ]);
    }
}
