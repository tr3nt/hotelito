<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Hotel;
use App\Models\Scopes\HotelScope;
use App\Services\PublicApi\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Marks a business model as owned by a hotel (tenant).
 * Requires a `hotel_id` column. Do not add `hotel_id` to `$fillable`.
 *
 * @mixin Model
 */
trait BelongsToHotel
{
    public static function bootBelongsToHotel(): void
    {
        static::addGlobalScope(new HotelScope);

        static::creating(function (Model $model): void {
            if ($model->getAttribute('hotel_id') !== null) {
                return;
            }

            $hotelId = app(TenantContext::class)->hotelId() ?? Auth::user()?->hotel_id;

            if ($hotelId !== null) {
                $model->setAttribute('hotel_id', $hotelId);
            }
        });
    }

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
