<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\StaffPaymentType;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\StaffPaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money paid to an employee: salary, tip, bonus or advance. Internal control only, with no tax stamping.
 * `hotel_id` and `user_id` are not fillable: RecordStaffPaymentAction sets them.
 */
#[Fillable(['employee_id', 'type', 'method', 'amount', 'paid_at', 'period_label', 'notes'])]
class StaffPayment extends Model
{
    /** @use HasFactory<StaffPaymentFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * Default attribute values, mirroring the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'salary',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StaffPaymentType::class,
            'method' => PaymentMethod::class,
            'amount' => 'decimal:2',
            'paid_at' => 'date:Y-m-d',
        ];
    }

    /**
     * Archived employees keep their payment history visible.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
