<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\Permission;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::ManageExpenses->value);
    }

    /**
     * `hotel_id` and `user_id` are never accepted: they come from the signed-in user.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'category' => ['required', Rule::enum(ExpenseCategory::class)],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'description' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * An expense cannot be dated after today in the hotel's time zone.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('expense_date')) {
                    return;
                }

                /** @var User $user */
                $user = $this->user();

                if ($this->string('expense_date')->toString() > $user->hotel->today()->toDateString()) {
                    $validator->errors()->add('expense_date', 'La fecha del gasto no puede ser futura.');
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
            'category.required' => 'Elige en qué categoría entra el gasto.',
            'category.enum' => 'La categoría no es válida. Elige una de la lista.',
            'method.required' => 'Elige cómo se pagó el gasto.',
            'method.enum' => 'La forma de pago no es válida. Elige una de la lista.',
            'description.required' => 'Escribe una descripción corta, por ejemplo «Recibo CFE noviembre».',
            'description.max' => 'La descripción es muy larga, usa máximo 150 caracteres.',
            'amount.required' => 'Escribe el monto del gasto.',
            'amount.numeric' => 'El monto debe ser un número, por ejemplo 850 u 850.50.',
            'amount.decimal' => 'El monto solo puede tener hasta 2 decimales.',
            'amount.gt' => 'El monto debe ser mayor a $0.00 MXN.',
            'amount.max' => 'El monto es demasiado alto. Revísalo.',
            'expense_date.required' => 'Elige la fecha del gasto.',
            'expense_date.date_format' => 'La fecha del gasto no es válida.',
            'reference.max' => 'La referencia es muy larga, usa máximo 100 caracteres.',
            'notes.max' => 'Las notas son muy largas, usa máximo 2,000 caracteres.',
        ];
    }
}
