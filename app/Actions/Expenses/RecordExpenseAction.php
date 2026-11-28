<?php

declare(strict_types=1);

namespace App\Actions\Expenses;

use App\Models\Expense;
use App\Models\User;

class RecordExpenseAction
{
    /**
     * Record an operating expense for the hotel of the user who registers it.
     *
     * @param  array<string, mixed>  $data  Validated input.
     */
    public function handle(User $user, array $data): Expense
    {
        $expense = new Expense($data);
        $expense->hotel_id = $user->hotel_id;
        $expense->user_id = $user->id;
        $expense->save();

        return $expense;
    }
}
