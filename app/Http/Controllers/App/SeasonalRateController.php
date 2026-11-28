<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\SeasonalRateType;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreSeasonalRateRequest;
use App\Http\Requests\App\UpdateSeasonalRateRequest;
use App\Http\Resources\SeasonalRateResource;
use App\Models\RoomType;
use App\Models\SeasonalRate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Seasonal and special-date rates. Everyone at the front desk can look at them; only users who can
 * manage rooms change them. `{seasonalRate}` resolves through the hotel scope, so another hotel's rule is a 404.
 */
class SeasonalRateController extends Controller
{
    public function index(Request $request): Response
    {
        $seasonalRates = SeasonalRate::query()
            ->with('roomType')
            ->orderBy('start_date')
            ->orderBy('name')
            ->get();

        return Inertia::render('App/SeasonalRates/Index', [
            'seasonalRates' => SeasonalRateResource::collection($seasonalRates)->resolve($request),
            'roomTypes' => RoomType::query()->orderBy('name')->get(['id', 'name', 'base_price'])
                ->map(fn (RoomType $roomType): array => [
                    'id' => $roomType->id,
                    'name' => $roomType->name,
                    'base_price' => (float) $roomType->base_price,
                ])->all(),
            'types' => SeasonalRateType::options(),
        ]);
    }

    public function store(StoreSeasonalRateRequest $request): RedirectResponse
    {
        $seasonalRate = SeasonalRate::create($request->validated());

        return back(fallback: route('app.seasonal-rates.index'))
            ->with('success', __('seasonal-rates.created', ['name' => $seasonalRate->name]));
    }

    public function update(UpdateSeasonalRateRequest $request, SeasonalRate $seasonalRate): RedirectResponse
    {
        $seasonalRate->update($request->validated());

        return back(fallback: route('app.seasonal-rates.index'))
            ->with('success', __('seasonal-rates.updated', ['name' => $seasonalRate->name]));
    }

    public function toggleActive(SeasonalRate $seasonalRate): RedirectResponse
    {
        $seasonalRate->update(['is_active' => ! $seasonalRate->is_active]);

        return back(fallback: route('app.seasonal-rates.index'))
            ->with('success', __($seasonalRate->is_active ? 'seasonal-rates.activated' : 'seasonal-rates.deactivated', ['name' => $seasonalRate->name]));
    }

    public function destroy(SeasonalRate $seasonalRate): RedirectResponse
    {
        $seasonalRate->delete();

        return back(fallback: route('app.seasonal-rates.index'))
            ->with('success', __('seasonal-rates.deleted', ['name' => $seasonalRate->name]));
    }
}
