<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Restricts every query to the hotel of the authenticated user.
 * The tenant always comes from the session user, never from request input.
 */
class HotelScope implements Scope
{
    /**
     * @param  Builder<Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $hotelId = Auth::user()?->hotel_id;

        if ($hotelId === null) {
            return;
        }

        $builder->where($model->qualifyColumn('hotel_id'), $hotelId);
    }
}
