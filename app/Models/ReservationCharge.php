<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ChargeCategory;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\ReservationChargeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A consumption or extra charged to a reservation's folio: restaurant, bar, laundry and so on.
 * `hotel_id`, `reservation_id`, `user_id` and `total_amount` are not fillable: RecordReservationChargeAction
 * sets them, and the total is always quantity x unit price.
 */
#[Fillable(['category', 'description', 'quantity', 'unit_price', 'charged_at', 'notes'])]
class ReservationCharge extends Model
{
    /** @use HasFactory<ReservationChargeFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * Default attribute values, mirroring the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'quantity' => 1,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => ChargeCategory::class,
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'charged_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
