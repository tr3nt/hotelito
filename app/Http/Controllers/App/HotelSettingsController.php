<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\UpdateHotelSettingsRequest;
use App\Http\Resources\HotelSettingsResource;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings of the authenticated user's own hotel. Owners only (`can:manage_settings`).
 * The hotel is never taken from the request.
 */
class HotelSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('App/Settings/Edit', [
            'hotel' => (new HotelSettingsResource($user->hotel))->resolve($request),
            'timezones' => Hotel::timezoneOptions(),
        ]);
    }

    public function update(UpdateHotelSettingsRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->hotel->update($request->validated());

        return redirect()
            ->route('app.settings.edit')
            ->with('success', __('settings.updated'));
    }
}
