<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\SpacePricingType;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreSpaceRequest;
use App\Http\Requests\App\UpdateSpaceRequest;
use App\Http\Resources\SpaceResource;
use App\Models\Space;
use App\Models\SpaceType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The spaces of the hotel that can be rented for events. Owners and managers only (`can:manage_rooms`);
 * `{space}` resolves through the hotel scope, so another hotel's space is a 404.
 */
class SpaceController extends Controller
{
    public function index(Request $request): Response
    {
        $spaces = Space::query()
            ->with('spaceType')
            ->withCount('bookings')
            ->orderBy('name')
            ->get();

        return Inertia::render('App/Spaces/Index', [
            'spaces' => SpaceResource::collection($spaces)->resolve($request),
            'spaceTypes' => SpaceType::query()->orderBy('name')->get(['id', 'name', 'is_active'])->map(fn (SpaceType $type): array => [
                'id' => $type->id,
                'name' => $type->name,
                'is_active' => $type->is_active,
            ])->all(),
            'pricingTypes' => SpacePricingType::options(),
        ]);
    }

    public function store(StoreSpaceRequest $request): RedirectResponse
    {
        $space = Space::create($request->validated());

        return back(fallback: route('app.spaces.index'))
            ->with('success', __('spaces.space_created', ['name' => $space->name]));
    }

    public function update(UpdateSpaceRequest $request, Space $space): RedirectResponse
    {
        $space->update($request->validated());

        return back(fallback: route('app.spaces.index'))
            ->with('success', __('spaces.space_updated', ['name' => $space->name]));
    }

    public function destroy(Space $space): RedirectResponse
    {
        if ($space->bookings()->exists()) {
            return back(fallback: route('app.spaces.index'))
                ->with('error', __('spaces.space_has_bookings', ['name' => $space->name]));
        }

        $space->delete();

        return back(fallback: route('app.spaces.index'))
            ->with('success', __('spaces.space_deleted', ['name' => $space->name]));
    }
}
