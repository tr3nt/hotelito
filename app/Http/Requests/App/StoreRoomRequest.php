<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\RoomStatus;
use App\Rules\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StoreRoomRequest extends FormRequest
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
            'room_type_id' => ['required', 'integer', TenantRule::exists('room_types', 'id')],
            'name' => ['required', 'string', 'max:255', $this->uniqueNameRule()],
            'floor' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::enum(RoomStatus::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * The name must be unique within the authenticated user's hotel only.
     */
    protected function uniqueNameRule(): Unique
    {
        return TenantRule::unique('rooms', 'name');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'room_type_id.required' => 'Elige el tipo de habitación.',
            'room_type_id.integer' => 'El tipo de habitación elegido no es válido.',
            'room_type_id.exists' => 'El tipo de habitación elegido no existe en tu hotel. Elige uno de la lista.',
            'name.required' => 'Escribe el número o nombre de la habitación.',
            'name.string' => 'El número o nombre de la habitación debe ser texto.',
            'name.max' => 'El número o nombre es muy largo, usa máximo 255 caracteres.',
            'name.unique' => 'Ya tienes una habitación con ese número o nombre. Elige otro.',
            'floor.max' => 'El piso es muy largo, usa máximo 255 caracteres.',
            'status.required' => 'Elige el estado de la habitación.',
            'status.enum' => 'El estado elegido no es válido. Elige uno de la lista.',
            'notes.max' => 'Las notas son muy largas, usa máximo 2,000 caracteres.',
            'is_active.required' => 'Indica si la habitación está activa.',
            'is_active.boolean' => 'El estado de la habitación no es válido.',
        ];
    }
}
