<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Models\Concerns\BelongsToHotel;
use Carbon\CarbonInterface;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A stay of a guest in a room. `hotel_id`, `code`, `nights`, `lodging_amount`, `extras_amount`, `total_amount`
 * and the check-in/out timestamps are not fillable: the reservation actions calculate and set them.
 * `total_amount` is the lodging plus the extras charged to the room (see RecalculateReservationTotalsAction).
 * `paid_amount` is a cached sum of the reservation's payments; only RecalculateReservationPaidAmountAction changes it.
 */
#[Fillable([
    'room_id',
    'guest_id',
    'check_in_date',
    'check_out_date',
    'adults',
    'children',
    'nightly_rate',
    'status',
    'source',
    'notes',
])]
class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * Default attribute values, mirroring the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'adults' => 2,
        'children' => 0,
        'paid_amount' => 0,
        'lodging_amount' => 0,
        'extras_amount' => 0,
        'status' => 'confirmed',
        'source' => 'direct',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'check_in_date' => 'date:Y-m-d',
            'check_out_date' => 'date:Y-m-d',
            'nights' => 'integer',
            'adults' => 'integer',
            'children' => 'integer',
            'nightly_rate' => 'decimal:2',
            'lodging_amount' => 'decimal:2',
            'extras_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'status' => ReservationStatus::class,
            'source' => ReservationSource::class,
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * Archived guests keep their reservations visible.
     *
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class)->withTrashed();
    }

    /**
     * @return HasMany<ReservationCharge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(ReservationCharge::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Amount still owed, in MXN.
     *
     * @return Attribute<float, never>
     */
    protected function balanceDue(): Attribute
    {
        return Attribute::get(fn (): float => round((float) $this->total_amount - (float) $this->paid_amount, 2));
    }

    /**
     * Reservations that hold their room: pending, confirmed or checked in.
     *
     * @param  Builder<Reservation>  $query
     */
    public function scopeBlockingAvailability(Builder $query): void
    {
        $query->whereIn('status', ReservationStatus::blockingStatuses());
    }

    /**
     * Guests who are in the hotel right now: reservations in `checked_in`.
     *
     * @param  Builder<Reservation>  $query
     */
    public function scopeCheckedIn(Builder $query): void
    {
        $query->where('status', ReservationStatus::CheckedIn);
    }

    /**
     * Reservations whose stay [check_in, check_out) overlaps the given range.
     * A stay ending on the day another begins does not overlap it.
     *
     * @param  Builder<Reservation>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $checkIn, CarbonInterface $checkOut): void
    {
        $query->where('check_in_date', '<', $checkOut->toDateString())
            ->where('check_out_date', '>', $checkIn->toDateString());
    }
}
