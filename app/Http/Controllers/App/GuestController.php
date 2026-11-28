<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreGuestRequest;
use App\Http\Requests\App\UpdateGuestRequest;
use App\Http\Resources\GuestResource;
use App\Http\Resources\GuestSummaryResource;
use App\Http\Resources\ReservationResource;
use App\Models\Guest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\Inertia;
use Inertia\Response;

class GuestController extends Controller
{
    private const PER_PAGE = 15;

    private const SEARCH_LIMIT = 10;

    private const STAYS_LIMIT = 50;

    public function index(Request $request): Response|RedirectResponse
    {
        $guests = $this->filteredGuests($request)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // After archiving the last guest of the last page, go back to the new last page.
        if ($guests->isEmpty() && $guests->currentPage() > 1) {
            return redirect()->route('app.guests.index', [
                ...$request->query(),
                'page' => $guests->lastPage(),
            ]);
        }

        return Inertia::render('App/Guests/Index', [
            'guests' => GuestResource::collection($guests)->resolve($request),
            'pagination' => [
                'current_page' => $guests->currentPage(),
                'last_page' => $guests->lastPage(),
                'per_page' => $guests->perPage(),
                'total' => $guests->total(),
                'from' => $guests->firstItem(),
                'to' => $guests->lastItem(),
            ],
            'documentTypes' => DocumentType::options(),
            'totalGuests' => Guest::query()->count(),
            'filters' => [
                'search' => trim((string) $request->query('search', '')),
                'vip' => $request->boolean('vip'),
            ],
        ]);
    }

    /**
     * Lightweight JSON lookup for autocomplete fields (for example, the future reservation form).
     */
    public function search(Request $request): AnonymousResourceCollection
    {
        $guests = $this->filteredGuests($request)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(self::SEARCH_LIMIT)
            ->get();

        return GuestSummaryResource::collection($guests);
    }

    /**
     * Stays of one guest, newest first, for the "Historial de estancias" section.
     */
    public function stays(Guest $guest): AnonymousResourceCollection
    {
        $reservations = $guest->reservations()
            ->with('room')
            ->orderByDesc('check_in_date')
            ->orderByDesc('id')
            ->limit(self::STAYS_LIMIT)
            ->get();

        return ReservationResource::collection($reservations);
    }

    public function store(StoreGuestRequest $request): RedirectResponse
    {
        $guest = Guest::create($request->validated());

        return back(fallback: route('app.guests.index'))
            ->with('success', __('guests.guest_created', ['name' => $guest->full_name]));
    }

    public function update(UpdateGuestRequest $request, Guest $guest): RedirectResponse
    {
        $guest->update($request->validated());

        return back(fallback: route('app.guests.index'))
            ->with('success', __('guests.guest_updated', ['name' => $guest->full_name]));
    }

    public function destroy(Guest $guest): RedirectResponse
    {
        $guest->delete();

        return back(fallback: route('app.guests.index'))
            ->with('success', __('guests.guest_deleted', ['name' => $guest->full_name]));
    }

    /**
     * @return Builder<Guest>
     */
    private function filteredGuests(Request $request): Builder
    {
        return Guest::query()
            ->search($request->query('search'))
            ->when($request->boolean('vip'), fn (Builder $query) => $query->where('is_vip', true));
    }
}
