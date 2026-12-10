<?php

declare(strict_types=1);

namespace App\Http\Requests\PublicApi;

use App\Rules\TenantRule;

class StorePublicReservationRequest extends PublicApiRequest
{
    protected function prepareForValidation(): void
    {
        $this->trimFields(['guest_name', 'guest_phone', 'guest_email', 'notes']);
    }

    /**
     * Only these fields are used; a price or a `hotel_id` sent by the client is never read.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $lastCheckOut = $this->lastCheckOut();

        return [
            'room_type_id' => ['required', 'integer', TenantRule::exists('room_types', 'id')->where('is_active', true)],
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->today()],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in', ...($lastCheckOut === null ? [] : ['before_or_equal:'.$lastCheckOut])],
            'guests_count' => ['required', 'integer', 'min:1', 'max:20'],
            'guest_name' => ['required', 'string', 'min:2', 'max:150'],
            'guest_phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+().\-\s]+$/'],
            'guest_email' => ['nullable', 'string', 'email:rfc', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            ...$this->honeypotRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->honeypotMessages(),
            'room_type_id.required' => 'Elige el tipo de habitación.',
            'room_type_id.integer' => __('public-api.room_type_not_found'),
            'room_type_id.exists' => __('public-api.room_type_not_found'),
            'check_in.required' => 'Indica la fecha de entrada.',
            'check_in.date_format' => 'La fecha de entrada debe tener el formato AAAA-MM-DD.',
            'check_in.after_or_equal' => 'La fecha de entrada no puede ser anterior a hoy.',
            'check_out.required' => 'Indica la fecha de salida.',
            'check_out.date_format' => 'La fecha de salida debe tener el formato AAAA-MM-DD.',
            'check_out.after' => 'La fecha de salida debe ser posterior a la de entrada.',
            'check_out.before_or_equal' => __('public-api.max_stay', ['nights' => self::MAX_NIGHTS]),
            'guests_count.required' => 'Indica cuántas personas se hospedarán.',
            'guests_count.integer' => 'El número de personas debe ser un número entero.',
            'guests_count.min' => 'El número de personas debe ser de al menos 1.',
            'guests_count.max' => 'El número de personas no puede ser mayor a 20.',
            'guest_name.required' => 'Escribe tu nombre completo.',
            'guest_name.min' => 'Escribe tu nombre completo.',
            'guest_name.max' => 'El nombre es muy largo, usa máximo 150 caracteres.',
            'guest_phone.required' => 'Escribe tu teléfono para que el hotel pueda contactarte.',
            'guest_phone.max' => 'El teléfono es muy largo, usa máximo 30 caracteres.',
            'guest_phone.regex' => 'El teléfono solo puede llevar números, espacios y los signos + - ( ).',
            'guest_email.email' => 'Revisa tu correo, parece que no es válido (por ejemplo, nombre@correo.com).',
            'guest_email.max' => 'El correo es muy largo, usa máximo 255 caracteres.',
            'notes.max' => 'Las notas son muy largas, usa máximo 500 caracteres.',
        ];
    }
}
