<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SeasonalRateType;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\SeasonalRateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A price rule for a range of dates (both ends inclusive): a percentage over the base rate or a
 * fixed price per night, for one room type or for the whole hotel. `hotel_id` is not fillable.
 */
#[Fillable(['room_type_id', 'name', 'start_date', 'end_date', 'type', 'value', 'is_active'])]
class SeasonalRate extends Model
{
    /** @use HasFactory<SeasonalRateFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * Default attribute values, mirroring the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'type' => SeasonalRateType::class,
            'value' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }
}
