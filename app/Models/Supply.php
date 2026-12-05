<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SupplyCategory;
use App\Enums\SupplyStatus;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\SupplyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A supply the hotel uses (bathroom, cleaning, linens, amenities) or sells from the minibar,
 * with a traffic-light status that anybody on the team can update.
 * `hotel_id`, `status` and who/when updated it are not fillable: UpdateSupplyStatusAction sets them.
 */
#[Fillable(['name', 'category', 'sale_price', 'notes', 'purchase_quantity', 'is_active'])]
class Supply extends Model
{
    /** @use HasFactory<SupplyFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * Default attribute values, mirroring the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'sufficient',
        'is_active' => true,
    ];

    /**
     * Only minibar products have a sale price, whatever was sent.
     */
    protected static function booted(): void
    {
        static::saving(function (Supply $supply): void {
            if ($supply->category !== SupplyCategory::Minibar) {
                $supply->sale_price = null;
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => SupplyCategory::class,
            'status' => SupplyStatus::class,
            'sale_price' => 'decimal:2',
            'status_updated_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_updated_by');
    }

    /**
     * Minibar products that can be charged to a room: active, in the minibar category and with a sale price.
     *
     * @param  Builder<Supply>  $query
     */
    public function scopeSellableFromMinibar(Builder $query): void
    {
        $query->where('is_active', true)
            ->where('category', SupplyCategory::Minibar)
            ->where('sale_price', '>', 0);
    }

    /**
     * Active supplies that are running low or out.
     *
     * @param  Builder<Supply>  $query
     */
    public function scopeNeedingRestock(Builder $query): void
    {
        $query->where('is_active', true)->whereIn('status', SupplyStatus::restockStatuses());
    }
}
