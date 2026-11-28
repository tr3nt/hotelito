<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\DocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGuestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Email and phone are intentionally not unique: families and couples often share them.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+().\-\s]+$/'],
            'document_type' => ['nullable', Rule::enum(DocumentType::class)],
            'document_number' => ['nullable', 'string', 'max:50'],
            'country' => ['required', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'is_vip' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.required' => 'Escribe el nombre del huésped.',
            'first_name.max' => 'El nombre es muy largo, usa máximo 255 caracteres.',
            'last_name.required' => 'Escribe los apellidos del huésped.',
            'last_name.max' => 'Los apellidos son muy largos, usa máximo 255 caracteres.',
            'email.email' => 'Revisa el correo, parece que no es válido (por ejemplo, nombre@correo.com).',
            'email.max' => 'El correo es muy largo, usa máximo 255 caracteres.',
            'phone.regex' => 'El teléfono solo puede llevar números, espacios y los signos + - ( ).',
            'phone.max' => 'El teléfono es muy largo, usa máximo 30 caracteres.',
            'document_type.enum' => 'El tipo de identificación no es válido. Elige uno de la lista.',
            'document_number.max' => 'El número de identificación es muy largo, usa máximo 50 caracteres.',
            'country.required' => 'Escribe el país del huésped.',
            'country.max' => 'El país es muy largo, usa máximo 255 caracteres.',
            'city.max' => 'La ciudad es muy larga, usa máximo 255 caracteres.',
            'is_vip.required' => 'Indica si el huésped es VIP.',
            'is_vip.boolean' => 'La marca VIP no es válida.',
            'notes.max' => 'Las notas son muy largas, usa máximo 2,000 caracteres.',
        ];
    }
}
