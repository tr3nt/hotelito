<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Rules\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Unique;

class StoreRoomTypeRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255', $this->uniqueNameRule()],
            'description' => ['nullable', 'string', 'max:2000'],
            'base_price' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'max_guests' => ['required', 'integer', 'min:1', 'max:20'],
            'bed_configuration' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * The name must be unique within the authenticated user's hotel only.
     */
    protected function uniqueNameRule(): Unique
    {
        return TenantRule::unique('room_types', 'name');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Escribe el nombre del tipo de habitación.',
            'name.string' => 'El nombre del tipo de habitación debe ser texto.',
            'name.max' => 'El nombre es muy largo, usa máximo 255 caracteres.',
            'name.unique' => 'Ya tienes un tipo de habitación con ese nombre. Elige otro nombre.',
            'description.max' => 'La descripción es muy larga, usa máximo 2,000 caracteres.',
            'base_price.required' => 'Escribe la tarifa base por noche.',
            'base_price.numeric' => 'La tarifa base debe ser un número, por ejemplo 1450 o 1450.50.',
            'base_price.decimal' => 'La tarifa base solo puede tener hasta 2 decimales.',
            'base_price.gt' => 'La tarifa base debe ser mayor a $0.00.',
            'base_price.max' => 'La tarifa base es demasiado alta. Revisa el monto.',
            'max_guests.required' => 'Indica cuántas personas caben como máximo.',
            'max_guests.integer' => 'La capacidad debe ser un número entero, por ejemplo 2.',
            'max_guests.min' => 'La capacidad debe ser de al menos 1 persona.',
            'max_guests.max' => 'La capacidad máxima permitida es de 20 personas.',
            'bed_configuration.max' => 'La configuración de camas es muy larga, usa máximo 255 caracteres.',
            'is_active.required' => 'Indica si el tipo de habitación está activo.',
            'is_active.boolean' => 'El estado del tipo de habitación no es válido.',
        ];
    }
}
