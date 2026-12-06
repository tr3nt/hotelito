<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class CloseCashShiftRequest extends FormRequest
{
    /**
     * Anyone with access to the front desk can close a cash shift.
     */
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
            'counted_cash' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'counted_cash.required' => 'Escribe el efectivo contado.',
            'counted_cash.numeric' => 'El efectivo debe ser un número, por ejemplo 500 o 500.50.',
            'counted_cash.decimal' => 'El efectivo solo puede tener hasta 2 decimales.',
            'counted_cash.min' => 'El efectivo no puede ser negativo.',
            'counted_cash.max' => 'El efectivo es demasiado alto. Revisa la cantidad.',
            'notes.string' => 'Las notas deben ser texto.',
            'notes.max' => 'Las notas son muy largas, usa máximo 500 caracteres.',
        ];
    }
}
