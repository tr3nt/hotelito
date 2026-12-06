<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class OpenCashShiftRequest extends FormRequest
{
    /**
     * Anyone with access to the front desk can open a cash shift.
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
            'opening_cash' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'opening_cash.required' => 'Escribe el fondo inicial en efectivo.',
            'opening_cash.numeric' => 'El fondo debe ser un número, por ejemplo 500 o 500.50.',
            'opening_cash.decimal' => 'El fondo solo puede tener hasta 2 decimales.',
            'opening_cash.min' => 'El fondo no puede ser negativo.',
            'opening_cash.max' => 'El fondo es demasiado alto. Revisa la cantidad.',
        ];
    }
}
