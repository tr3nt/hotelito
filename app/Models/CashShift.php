<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CashShiftStatus;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\CashShiftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A cash shift (turno de caja) tracks cash, card and transfer payments received during an operating shift.
 * `hotel_id` and `opened_by` are not fillable: the actions set them from the authenticated user.
 */
#[Fillable(['opening_cash', 'counted_cash', 'closed_by', 'closed_at', 'expected_cash', 'expected_card', 'expected_transfer', 'cash_difference', 'notes', 'status'])]
class CashShift extends Model
{
    /** @use HasFactory<CashShiftFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * Default attribute values, mirroring the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'open',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opening_cash' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'cash_difference' => 'decimal:2',
            'expected_card' => 'decimal:2',
            'expected_transfer' => 'decimal:2',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'status' => CashShiftStatus::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function openedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * Find the currently open shift for the user's hotel, if one exists.
     *
     * @param  Builder<CashShift>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', CashShiftStatus::Open->value);
    }

    /**
     * Order shifts by most recent opened_at first.
     *
     * @param  Builder<CashShift>  $query
     */
    public function scopeLatest(Builder $query): void
    {
        $query->orderByDesc('opened_at')->orderByDesc('id');
    }
}
