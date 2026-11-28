<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Models\Employee;
use App\Models\StaffPayment;
use Illuminate\Support\Facades\Auth;
use LogicException;

class RecordStaffPaymentAction
{
    /**
     * Record a salary, tip, bonus or advance paid to an employee.
     *
     * The hotel comes from the employee and the author from the authenticated user, never from the input.
     * Without a date, the payment is dated today in the hotel's time zone.
     *
     * @param  array{type: string, method: string, amount: int|float|string, paid_at?: string|null, period_label?: string|null, notes?: string|null}  $data
     */
    public function handle(Employee $employee, array $data): StaffPayment
    {
        $userId = Auth::id() ?? throw new LogicException('Recording a staff payment requires an authenticated user.');

        $payment = new StaffPayment([
            'employee_id' => $employee->id,
            'type' => $data['type'],
            'method' => $data['method'],
            'amount' => round((float) $data['amount'], 2),
            'paid_at' => $data['paid_at'] ?? $employee->hotel->today()->toDateString(),
            'period_label' => $data['period_label'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);
        $payment->hotel_id = $employee->hotel_id;
        $payment->user_id = $userId;
        $payment->save();

        return $payment->load(['employee', 'user']);
    }
}
