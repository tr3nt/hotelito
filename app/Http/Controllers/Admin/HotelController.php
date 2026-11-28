<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Platform\CreateHotelWithOwnerAction;
use App\Enums\SubscriptionPlan;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreHotelRequest;
use App\Http\Requests\Admin\UpdateHotelRequest;
use App\Http\Resources\AdminHotelResource;
use App\Models\Hotel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform administration of the client hotels. Superadmins only.
 * Hotel is not tenant-scoped, and the counts below explicitly skip the tenant scopes of rooms and reservations.
 */
class HotelController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $plan = SubscriptionPlan::tryFrom((string) $request->query('plan', ''));
        $status = in_array($request->query('status'), ['active', 'suspended'], true) ? $request->query('status') : null;

        $hotels = Hotel::query()
            ->with('owner')
            ->withCount([
                'rooms' => fn (Builder $rooms) => $rooms->withoutGlobalScopes(),
                'reservations' => fn (Builder $reservations) => $reservations->withoutGlobalScopes(),
                'users',
            ])
            ->when($search !== '', fn (Builder $query) => $this->applySearch($query, $search))
            ->when($plan !== null, fn (Builder $query) => $query->where('plan', $plan))
            ->when($status !== null, fn (Builder $query) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('Admin/Hotels/Index', [
            'today' => CarbonImmutable::now('America/Mexico_City')->toDateString(),
            'hotels' => AdminHotelResource::collection($hotels)->resolve($request),
            'pagination' => [
                'current_page' => $hotels->currentPage(),
                'last_page' => $hotels->lastPage(),
                'per_page' => $hotels->perPage(),
                'total' => $hotels->total(),
                'from' => $hotels->firstItem(),
                'to' => $hotels->lastItem(),
            ],
            'plans' => SubscriptionPlan::options(),
            'filters' => [
                'search' => $search,
                'plan' => $plan?->value,
                'status' => $status,
            ],
        ]);
    }

    public function store(StoreHotelRequest $request, CreateHotelWithOwnerAction $createHotel): RedirectResponse
    {
        $hotel = $createHotel->handle($request->validated());

        return back(fallback: route('admin.hotels.index'))
            ->with('success', __('admin.hotel_created', ['hotel' => $hotel->name, 'owner' => $hotel->owner->name]));
    }

    public function update(UpdateHotelRequest $request, Hotel $hotel): RedirectResponse
    {
        $hotel->update($request->validated());

        return back(fallback: route('admin.hotels.index'))
            ->with('success', __('admin.hotel_updated', ['hotel' => $hotel->name]));
    }

    /**
     * Suspending a hotel closes its panel to everyone on its team; reactivating it opens it again.
     */
    public function toggleActive(Hotel $hotel): RedirectResponse
    {
        $hotel->is_active = ! $hotel->is_active;
        $hotel->save();

        return back(fallback: route('admin.hotels.index'))
            ->with('success', __($hotel->is_active ? 'admin.hotel_reactivated' : 'admin.hotel_suspended', ['hotel' => $hotel->name]));
    }

    /**
     * Match the name, the city, the state or the email of the hotel's owner.
     *
     * @param  Builder<Hotel>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        $like = '%'.$search.'%';

        $query->where(function (Builder $query) use ($like): void {
            $query->where('name', 'like', $like)
                ->orWhere('city', 'like', $like)
                ->orWhere('state', 'like', $like)
                ->orWhereHas('users', fn (Builder $users) => $users
                    ->where('role', UserRole::Owner->value)
                    ->where('email', 'like', $like));
        });
    }
}
