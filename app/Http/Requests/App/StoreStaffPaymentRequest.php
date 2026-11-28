<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\PaymentMethod;
use App\Enums\StaffPaymentType;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreStaffPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(StaffPaymentType::class)],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'paid_at' => ['nullable', 'date_format:Y-m-d'],
            'period_label' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * A payment cannot be dated after today in the hotel's time zone.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('paid_at') || $this->input('paid_at') === null) {
                    return;
                }

                /** @var User $user */
                $user = $this->user();

                if ($this->string('paid_at')->toString() > $user->hotel->today()->toDateString()) {
                    $validator->errors()->add('paid_at', 'La fecha del pago no puede ser futura.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Elige qué tipo de pago es: sueldo, propina, bono o adelanto.',
            'type.enum' => 'El tipo de pago no es válido. Elige uno de la lista.',
            'method.required' => 'Elige cómo se pagó.',
            'method.enum' => 'La forma de pago no es válida. Elige una de la lista.',
            'amount.required' => 'Escribe el monto.',
            'amount.numeric' => 'El monto debe ser un número, por ejemplo 500 o 500.50.',
            'amount.decimal' => 'El monto solo puede tener hasta 2 decimales.',
            'amount.gt' => 'El monto debe ser mayor a $0.00.',
            'amount.max' => 'El monto es demasiado alto. Revisa la cantidad.',
            'paid_at.date_format' => 'La fecha del pago no es válida.',
            'period_label.max' => 'El periodo es muy largo, usa máximo 100 caracteres.',
            'notes.max' => 'Las notas son muy largas, usa máximo 2,000 caracteres.',
        ];
    }
}
