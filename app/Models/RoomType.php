<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToHotel;
use Database\Factories\RoomTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A category of rooms sharing price, capacity and bed setup. `hotel_id` is not fillable.
 */
#[Fillable(['name', 'description', 'base_price', 'max_guests', 'bed_configuration', 'is_active'])]
class RoomType extends Model
{
    /** @use HasFactory<RoomTypeFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'max_guests' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /**
     * @return HasMany<SeasonalRate, $this>
     */
    public function seasonalRates(): HasMany
    {
        return $this->hasMany(SeasonalRate::class);
    }
}
