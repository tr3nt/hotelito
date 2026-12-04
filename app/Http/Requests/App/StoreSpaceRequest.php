<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\SpacePricingType;
use App\Rules\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StoreSpaceRequest extends FormRequest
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
            'space_type_id' => ['required', 'integer', TenantRule::exists('space_types', 'id')],
            'name' => ['required', 'string', 'max:100', $this->uniqueNameRule()],
            'capacity' => ['required', 'integer', 'min:1', 'max:100000'],
            'pricing_type' => ['required', Rule::enum(SpacePricingType::class)],
            'base_price' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * The name must be unique within the authenticated user's hotel only.
     */
    protected function uniqueNameRule(): Unique
    {
        return TenantRule::unique('spaces', 'name');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'space_type_id.required' => 'Elige el tipo de espacio.',
            'space_type_id.integer' => 'El tipo de espacio no es válido.',
            'space_type_id.exists' => 'El tipo de espacio elegido no existe. Elige uno de la lista.',
            'name.required' => 'Escribe el nombre del espacio.',
            'name.string' => 'El nombre del espacio debe ser texto.',
            'name.max' => 'El nombre es muy largo, usa máximo 100 caracteres.',
            'name.unique' => 'Ya tienes un espacio con ese nombre. Elige otro nombre.',
            'capacity.required' => 'Indica cuántas personas caben.',
            'capacity.integer' => 'La capacidad debe ser un número entero, por ejemplo 120.',
            'capacity.min' => 'La capacidad debe ser de al menos 1 persona.',
            'capacity.max' => 'La capacidad es demasiado alta. Revisa el número.',
            'pricing_type.required' => 'Elige cómo se cobra el espacio.',
            'pricing_type.enum' => 'El esquema de cobro no es válido. Elige uno de la lista.',
            'base_price.required' => 'Escribe el precio base.',
            'base_price.numeric' => 'El precio base debe ser un número, por ejemplo 8000 o 8000.50.',
            'base_price.decimal' => 'El precio base solo puede tener hasta 2 decimales.',
            'base_price.gt' => 'El precio base debe ser mayor a $0.00.',
            'base_price.max' => 'El precio base es demasiado alto. Revisa el monto.',
            'description.max' => 'La descripción es muy larga, usa máximo 2,000 caracteres.',
            'is_active.required' => 'Indica si el espacio está activo.',
            'is_active.boolean' => 'El estado del espacio no es válido.',
        ];
    }
}
