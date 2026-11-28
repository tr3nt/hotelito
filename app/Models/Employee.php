<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PayFrequency;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person who works at the hotel and gets paid, with or without a login.
 * `hotel_id` and `is_active` are not fillable: the hotel comes from the session and activation has its own action.
 */
#[Fillable(['user_id', 'full_name', 'position', 'phone', 'pay_frequency', 'base_pay', 'hired_at', 'notes'])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use BelongsToHotel, HasFactory, SoftDeletes;

    /**
     * Default attribute values, mirroring the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'pay_frequency' => 'weekly',
        'base_pay' => 0,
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
            'pay_frequency' => PayFrequency::class,
            'base_pay' => 'decimal:2',
            'hired_at' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<StaffPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(StaffPayment::class);
    }
}
