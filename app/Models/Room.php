<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A physical room of a hotel. `hotel_id` is not fillable.
 */
#[Fillable(['room_type_id', 'name', 'floor', 'status', 'notes', 'is_active'])]
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * Default attribute values, mirroring the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'available',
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
            'status' => RoomStatus::class,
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

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * The stay in progress: the reservation currently checked in to this room, if any.
     * Occupancy is derived from reservations; `status` only describes the room's physical state.
     *
     * @return HasOne<Reservation, $this>
     */
    public function currentReservation(): HasOne
    {
        return $this->hasOne(Reservation::class)->ofMany(
            ['check_in_date' => 'max', 'id' => 'max'],
            fn (Builder $query) => $query->where('status', ReservationStatus::CheckedIn),
        );
    }
}
