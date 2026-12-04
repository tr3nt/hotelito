<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreSpaceTypeRequest;
use App\Http\Requests\App\UpdateSpaceTypeRequest;
use App\Http\Resources\SpaceTypeResource;
use App\Models\SpaceType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Types of spaces for events ("Salón de fiestas", "Jardín"…). Owners and managers only (`can:manage_rooms`);
 * `{spaceType}` resolves through the hotel scope, so another hotel's type is a 404.
 */
class SpaceTypeController extends Controller
{
    public function index(Request $request): Response
    {
        $spaceTypes = SpaceType::query()
            ->withCount('spaces')
            ->orderBy('name')
            ->get();

        return Inertia::render('App/SpaceTypes/Index', [
            'spaceTypes' => SpaceTypeResource::collection($spaceTypes)->resolve($request),
        ]);
    }

    public function store(StoreSpaceTypeRequest $request): RedirectResponse
    {
        $spaceType = SpaceType::create($request->validated());

        return back(fallback: route('app.space-types.index'))
            ->with('success', __('spaces.space_type_created', ['name' => $spaceType->name]));
    }

    public function update(UpdateSpaceTypeRequest $request, SpaceType $spaceType): RedirectResponse
    {
        $spaceType->update($request->validated());

        return back(fallback: route('app.space-types.index'))
            ->with('success', __('spaces.space_type_updated', ['name' => $spaceType->name]));
    }

    public function destroy(SpaceType $spaceType): RedirectResponse
    {
        if ($spaceType->spaces()->exists()) {
            return back(fallback: route('app.space-types.index'))
                ->with('error', __('spaces.space_type_has_spaces', ['name' => $spaceType->name]));
        }

        $spaceType->delete();

        return back(fallback: route('app.space-types.index'))
            ->with('success', __('spaces.space_type_deleted', ['name' => $spaceType->name]));
    }
}
