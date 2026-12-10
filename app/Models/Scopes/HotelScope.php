<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Services\PublicApi\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Restricts every query to the hotel of the authenticated user, or to the hotel of a verified public API key.
 * The tenant never comes from request input.
 */
class HotelScope implements Scope
{
    /**
     * @param  Builder<Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        // The public API has no session; its hotel comes from the verified key and wins over any user.
        $hotelId = app(TenantContext::class)->hotelId() ?? Auth::user()?->hotel_id;

        if ($hotelId === null) {
            return;
        }

        $builder->where($model->qualifyColumn('hotel_id'), $hotelId);
    }
}
