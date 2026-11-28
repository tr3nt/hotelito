<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\PayFrequency;
use App\Rules\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StoreEmployeeRequest extends FormRequest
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
            'user_id' => ['nullable', 'integer', TenantRule::exists('users', 'id'), $this->uniqueUserRule()],
            'full_name' => ['required', 'string', 'max:255'],
            'position' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+().\-\s]+$/'],
            'pay_frequency' => ['required', Rule::enum(PayFrequency::class)],
            'base_pay' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'hired_at' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * A login account can be linked to one active employee at most.
     */
    protected function uniqueUserRule(): Unique
    {
        return TenantRule::unique('employees', 'user_id')->whereNull('deleted_at');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.integer' => 'La cuenta elegida no es válida.',
            'user_id.exists' => 'La cuenta elegida no pertenece a tu hotel. Elige una de la lista.',
            'user_id.unique' => 'Esa cuenta ya está vinculada a otro empleado.',
            'full_name.required' => 'Escribe el nombre completo del empleado.',
            'full_name.max' => 'El nombre es muy largo, usa máximo 255 caracteres.',
            'position.required' => 'Escribe el puesto, por ejemplo «Recamarera».',
            'position.max' => 'El puesto es muy largo, usa máximo 100 caracteres.',
            'phone.regex' => 'El teléfono solo puede llevar números, espacios y los signos + - ( ).',
            'phone.max' => 'El teléfono es muy largo, usa máximo 30 caracteres.',
            'pay_frequency.required' => 'Elige cada cuándo se le paga.',
            'pay_frequency.enum' => 'La frecuencia de pago no es válida. Elige una de la lista.',
            'base_pay.required' => 'Escribe el sueldo base. Si no tiene sueldo fijo, escribe 0.',
            'base_pay.numeric' => 'El sueldo base debe ser un número, por ejemplo 1500 o 1500.50.',
            'base_pay.decimal' => 'El sueldo base solo puede tener hasta 2 decimales.',
            'base_pay.min' => 'El sueldo base no puede ser negativo.',
            'base_pay.max' => 'El sueldo base es demasiado alto. Revisa el monto.',
            'hired_at.date_format' => 'La fecha de ingreso no es válida.',
            'notes.max' => 'Las notas son muy largas, usa máximo 2,000 caracteres.',
        ];
    }
}
