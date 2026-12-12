<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BookingSource;
use App\Enums\SpaceBookingStatus;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\SpaceBookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An event in a space: a wedding, a birthday, a company meal. `hotel_id`, `status` and `created_by` are not fillable:
 * the actions set them. The money paid is the sum of its payments, so it can never drift from them.
 */
#[Fillable([
    'space_id',
    'guest_id',
    'client_name',
    'client_phone',
    'client_email',
    'event_name',
    'event_date',
    'start_time',
    'end_time',
    'guests_count',
    'total_amount',
    'notes',
    'origin',
])]
class SpaceBooking extends Model
{
    /** @use HasFactory<SpaceBookingFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * Default attribute values, mirroring the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
        'origin' => 'panel',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'guests_count' => 'integer',
            'total_amount' => 'decimal:2',
            'status' => SpaceBookingStatus::class,
            'origin' => BookingSource::class,
        ];
    }

    /**
     * @return BelongsTo<Space, $this>
     */
    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<SpaceBookingPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SpaceBookingPayment::class);
    }

    /**
     * What has been paid so far. Uses the `payments_sum_amount` loaded with `withSum('payments', 'amount')` when it is there.
     *
     * @return Attribute<float, never>
     */
    protected function paidAmount(): Attribute
    {
        return Attribute::get(fn (): float => round((float) ($this->payments_sum_amount ?? $this->payments()->sum('amount')), 2));
    }

    /**
     * What is still owed, never below zero.
     *
     * @return Attribute<float, never>
     */
    protected function balanceDue(): Attribute
    {
        return Attribute::get(fn (): float => max(0.0, round((float) $this->total_amount - $this->paid_amount, 2)));
    }
}
