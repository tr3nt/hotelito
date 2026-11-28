<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money the hotel spends to operate: utilities, supplies, repairs, laundry, rent and taxes.
 * `hotel_id` and `user_id` are not fillable: RecordExpenseAction sets them from the authenticated user.
 */
#[Fillable(['category', 'method', 'description', 'amount', 'expense_date', 'reference', 'notes'])]
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => ExpenseCategory::class,
            'method' => PaymentMethod::class,
            'amount' => 'decimal:2',
            'expense_date' => 'date:Y-m-d',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
