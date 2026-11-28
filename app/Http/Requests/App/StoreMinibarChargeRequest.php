<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\SupplyCategory;
use App\Rules\TenantRule;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A minibar consumption reported from the cleaning board. The price is never part of the request.
 */
class StoreMinibarChargeRequest extends FormRequest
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
            'supply_id' => [
                'required',
                'integer',
                TenantRule::exists('supplies', 'id')
                    ->where('is_active', true)
                    ->where('category', SupplyCategory::Minibar->value)
                    ->using(fn (Builder $query) => $query->where('sale_price', '>', 0)),
            ],
            'quantity' => ['required', 'integer', 'between:1,20'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'supply_id.required' => 'Elige el producto que se consumió.',
            'supply_id.integer' => 'El producto elegido no es válido.',
            'supply_id.exists' => 'Ese producto no está disponible en el frigobar de tu hotel. Elige uno de la lista.',
            'quantity.required' => 'Indica cuántas piezas se consumieron.',
            'quantity.integer' => 'La cantidad debe ser un número entero.',
            'quantity.between' => 'La cantidad debe ser de 1 a 20 piezas.',
            'notes.max' => 'La nota es muy larga, usa máximo 255 caracteres.',
        ];
    }
}
