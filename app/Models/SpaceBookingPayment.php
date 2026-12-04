<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\SpaceBookingPaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money received for an event: a deposit or a payment. `hotel_id` and `received_by` are not fillable: the action sets them.
 */
#[Fillable(['space_booking_id', 'method', 'amount', 'paid_at', 'notes'])]
class SpaceBookingPayment extends Model
{
    /** @use HasFactory<SpaceBookingPaymentFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SpaceBooking, $this>
     */
    public function spaceBooking(): BelongsTo
    {
        return $this->belongsTo(SpaceBooking::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
