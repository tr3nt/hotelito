<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Rules\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Unique;

class StoreSpaceTypeRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100', $this->uniqueNameRule()],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * The name must be unique within the authenticated user's hotel only.
     */
    protected function uniqueNameRule(): Unique
    {
        return TenantRule::unique('space_types', 'name');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Escribe el nombre del tipo de espacio.',
            'name.string' => 'El nombre del tipo de espacio debe ser texto.',
            'name.max' => 'El nombre es muy largo, usa máximo 100 caracteres.',
            'name.unique' => 'Ya tienes un tipo de espacio con ese nombre. Elige otro nombre.',
            'description.max' => 'La descripción es muy larga, usa máximo 2,000 caracteres.',
            'is_active.required' => 'Indica si el tipo de espacio está activo.',
            'is_active.boolean' => 'El estado del tipo de espacio no es válido.',
        ];
    }
}
