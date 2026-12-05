<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\SupplyCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The sale price only matters for minibar products; for any other category the model drops it.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::enum(SupplyCategory::class)],
            'sale_price' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'notes' => ['nullable', 'string', 'max:255'],
            'purchase_quantity' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Escribe el nombre del insumo, por ejemplo «Papel higiénico».',
            'name.max' => 'El nombre es muy largo, usa máximo 120 caracteres.',
            'category.required' => 'Elige la categoría del insumo.',
            'category.enum' => 'La categoría elegida no es válida. Elige una de la lista.',
            'sale_price.numeric' => 'El precio debe ser un número, por ejemplo 35 o 35.50.',
            'sale_price.decimal' => 'El precio solo puede tener hasta 2 decimales.',
            'sale_price.gt' => 'El precio de venta debe ser mayor a $0.00.',
            'sale_price.max' => 'El precio es demasiado alto. Revisa el monto.',
            'notes.max' => 'La nota es muy larga, usa máximo 255 caracteres.',
            'purchase_quantity.string' => 'La cantidad a comprar debe ser texto, por ejemplo «3 cajas».',
            'purchase_quantity.max' => 'La cantidad a comprar es muy larga, usa máximo 100 caracteres.',
            'is_active.boolean' => 'El estado del insumo no es válido.',
        ];
    }
}
