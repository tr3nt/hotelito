<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePaymentRequest extends FormRequest
{
    /**
     * Anyone can record a payment, but refunds need the `refund_payments` permission.
     */
    public function authorize(): bool
    {
        if ($this->input('type') === PaymentType::Refund->value) {
            return $this->user()->can(Permission::RefundPayments->value);
        }

        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(PaymentType::class)],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'paid_at' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * A payment cannot be dated in the future. The date is read in the hotel's time zone.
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

                if (CarbonImmutable::parse($this->string('paid_at')->toString(), $user->hotel->timezone)->isFuture()) {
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
            'type.required' => 'Elige si es un pago o una devolución.',
            'type.enum' => 'El tipo de movimiento no es válido. Elige pago o devolución.',
            'method.required' => 'Elige cómo se pagó.',
            'method.enum' => 'La forma de pago no es válida. Elige una de la lista.',
            'amount.required' => 'Escribe el monto.',
            'amount.numeric' => 'El monto debe ser un número, por ejemplo 500 o 500.50.',
            'amount.decimal' => 'El monto solo puede tener hasta 2 decimales.',
            'amount.gt' => 'El monto debe ser mayor a $0.00.',
            'amount.max' => 'El monto es demasiado alto. Revisa la cantidad.',
            'paid_at.date' => 'La fecha del pago no es válida.',
            'reference.max' => 'La referencia es muy larga, usa máximo 100 caracteres.',
            'notes.max' => 'Las notas son muy largas, usa máximo 2,000 caracteres.',
        ];
    }
}
