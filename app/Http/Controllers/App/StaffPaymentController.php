<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Staff\RecordStaffPaymentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreStaffPaymentRequest;
use App\Models\Employee;
use App\Models\StaffPayment;
use Illuminate\Http\RedirectResponse;

class StaffPaymentController extends Controller
{
    public function store(StoreStaffPaymentRequest $request, Employee $employee, RecordStaffPaymentAction $recordPayment): RedirectResponse
    {
        $payment = $recordPayment->handle($employee, $request->validated());

        return back(fallback: route('app.staff.index'))
            ->with('success', __('staff.payment_recorded', [
                'type' => mb_strtolower($payment->type->label()),
                'amount' => '$'.number_format((float) $payment->amount, 2).' MXN',
                'name' => $employee->full_name,
            ]));
    }

    public function destroy(StaffPayment $staffPayment): RedirectResponse
    {
        $staffPayment->loadMissing('employee');
        $staffPayment->delete();

        return back(fallback: route('app.staff.index'))
            ->with('success', __('staff.payment_deleted', [
                'amount' => '$'.number_format((float) $staffPayment->amount, 2).' MXN',
                'name' => $staffPayment->employee->full_name,
            ]));
    }
}
