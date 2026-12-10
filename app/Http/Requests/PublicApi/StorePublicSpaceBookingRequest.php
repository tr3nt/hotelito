<?php

declare(strict_types=1);

namespace App\Http\Requests\PublicApi;

use App\Rules\TenantRule;

class StorePublicSpaceBookingRequest extends PublicApiRequest
{
    protected function prepareForValidation(): void
    {
        $this->trimFields(['event_name', 'client_name', 'client_phone', 'client_email', 'notes']);
    }

    /**
     * Only these fields are used; a price, a status or a `hotel_id` sent by the client is never read.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'space_id' => ['required', 'integer', TenantRule::exists('spaces', 'id')->where('is_active', true)],
            'event_name' => ['required', 'string', 'max:150'],
            'event_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->today()],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'client_name' => ['required', 'string', 'min:2', 'max:150'],
            'client_phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+().\-\s]+$/'],
            'client_email' => ['nullable', 'string', 'email:rfc', 'max:255'],
            'guests_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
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
            'space_id.required' => 'Elige el espacio del evento.',
            'space_id.integer' => __('public-api.space_not_found'),
            'space_id.exists' => __('public-api.space_not_found'),
            'event_name.required' => 'Escribe el nombre del evento, por ejemplo «Boda Familia López».',
            'event_name.max' => 'El nombre del evento es muy largo, usa máximo 150 caracteres.',
            'event_date.required' => 'Elige la fecha del evento.',
            'event_date.date_format' => 'La fecha del evento debe tener el formato AAAA-MM-DD.',
            'event_date.after_or_equal' => 'La fecha del evento no puede ser anterior a hoy.',
            'start_time.required' => 'Elige la hora de inicio.',
            'start_time.date_format' => 'La hora de inicio debe tener el formato HH:MM, por ejemplo 14:00.',
            'end_time.required' => 'Elige la hora de fin.',
            'end_time.date_format' => 'La hora de fin debe tener el formato HH:MM, por ejemplo 22:00.',
            'end_time.after' => 'La hora de fin debe ser posterior a la hora de inicio.',
            'client_name.required' => 'Escribe tu nombre completo.',
            'client_name.min' => 'Escribe tu nombre completo.',
            'client_name.max' => 'El nombre es muy largo, usa máximo 150 caracteres.',
            'client_phone.required' => 'Escribe tu teléfono para que el hotel pueda contactarte.',
            'client_phone.max' => 'El teléfono es muy largo, usa máximo 30 caracteres.',
            'client_phone.regex' => 'El teléfono solo puede llevar números, espacios y los signos + - ( ).',
            'client_email.email' => 'Revisa tu correo, parece que no es válido (por ejemplo, nombre@correo.com).',
            'client_email.max' => 'El correo es muy largo, usa máximo 255 caracteres.',
            'guests_count.integer' => 'El número de invitados debe ser un número entero.',
            'guests_count.min' => 'El número de invitados debe ser de al menos 1.',
            'guests_count.max' => 'El número de invitados es demasiado alto. Revisa el número.',
            'notes.max' => 'Las notas son muy largas, usa máximo 500 caracteres.',
        ];
    }
}
