<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SpacePricingType;
use App\Models\Concerns\BelongsToHotel;
use Carbon\CarbonImmutable;
use Database\Factories\SpaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place of the hotel that can be rented for an event (a hall, a garden, the restaurant). `hotel_id` is not fillable.
 */
#[Fillable(['space_type_id', 'name', 'capacity', 'pricing_type', 'base_price', 'description', 'is_active'])]
class Space extends Model
{
    /** @use HasFactory<SpaceFactory> */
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
            'capacity' => 'integer',
            'pricing_type' => SpacePricingType::class,
            'base_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<SpaceType, $this>
     */
    public function spaceType(): BelongsTo
    {
        return $this->belongsTo(SpaceType::class);
    }

    /**
     * @return HasMany<SpaceBooking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(SpaceBooking::class);
    }

    /**
     * The price to suggest for an event from `$startTime` to `$endTime` (`H:i` or `H:i:s`): the base price for a whole
     * event or day, and the base price times the hours (with fractions) when it is charged per hour.
     * The person can change the final total by hand for a negotiated price or extras.
     */
    public function suggestedTotal(string $startTime, string $endTime): float
    {
        if ($this->pricing_type !== SpacePricingType::PerHour) {
            return round((float) $this->base_price, 2);
        }

        $start = CarbonImmutable::parse('2000-01-01 '.$startTime);
        $end = CarbonImmutable::parse('2000-01-01 '.$endTime);
        $hours = max(0, $start->diffInMinutes($end, false)) / 60;

        return round((float) $this->base_price * $hours, 2);
    }
}
