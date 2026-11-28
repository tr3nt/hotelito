<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\ChargeCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReservationChargeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The subtotal, the user and the hotel are never accepted: the server sets them.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'category' => ['required', Rule::enum(ChargeCategory::class)],
            'description' => ['required', 'string', 'max:150'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'unit_price' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category.required' => 'Elige de qué tipo es el cargo.',
            'category.enum' => 'El tipo de cargo no es válido. Elige uno de la lista.',
            'description.required' => 'Escribe qué se consumió, por ejemplo «2 chilaquiles y 2 cafés».',
            'description.max' => 'La descripción es muy larga, usa máximo 150 caracteres.',
            'quantity.required' => 'Indica la cantidad.',
            'quantity.integer' => 'La cantidad debe ser un número entero.',
            'quantity.min' => 'La cantidad debe ser de al menos 1.',
            'quantity.max' => 'La cantidad no puede ser mayor a 99.',
            'unit_price.required' => 'Escribe el precio de cada pieza o servicio.',
            'unit_price.numeric' => 'El precio debe ser un número, por ejemplo 85 u 85.50.',
            'unit_price.decimal' => 'El precio solo puede tener hasta 2 decimales.',
            'unit_price.gt' => 'El precio debe ser mayor a $0.00 MXN.',
            'unit_price.max' => 'El precio es demasiado alto. Revísalo.',
            'notes.max' => 'Las notas son muy largas, usa máximo 500 caracteres.',
        ];
    }
}
