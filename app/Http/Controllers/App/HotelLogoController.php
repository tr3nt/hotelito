<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\UpdateHotelLogoRequest;
use App\Models\User;
use App\Services\HotelLogoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The logo of the signed-in user's own hotel. Owners and managers (`can:manage_logo`).
 * The hotel is never taken from the request.
 */
class HotelLogoController extends Controller
{
    public function update(UpdateHotelLogoRequest $request, HotelLogoService $logos): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $logos->store($user->hotel, $request->file('logo'));

        return back(fallback: route('app.settings.edit'))->with('success', __('settings.logo_updated'));
    }

    public function destroy(Request $request, HotelLogoService $logos): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $logos->remove($user->hotel);

        return back(fallback: route('app.settings.edit'))->with('success', __('settings.logo_removed'));
    }
}
