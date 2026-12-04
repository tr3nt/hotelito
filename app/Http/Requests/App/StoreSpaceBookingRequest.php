<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Rules\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreSpaceBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Trim what is typed so a name of spaces is not accepted.
     */
    protected function prepareForValidation(): void
    {
        foreach (['client_name', 'client_phone', 'client_email', 'event_name'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'space_id' => ['required', 'integer', TenantRule::exists('spaces', 'id')],
            'guest_id' => ['nullable', 'integer', TenantRule::exists('guests', 'id')->whereNull('deleted_at')],
            'client_name' => ['required', 'string', 'max:150'],
            'client_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+().\-\s]+$/'],
            'client_email' => ['nullable', 'string', 'email', 'max:255'],
            'event_name' => ['required', 'string', 'max:150'],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'guests_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'total_amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'space_id.required' => 'Elige el espacio del evento.',
            'space_id.exists' => 'El espacio elegido no existe. Elige uno de la lista.',
            'guest_id.exists' => 'El huésped elegido no existe. Búscalo de nuevo o déjalo vacío.',
            'client_name.required' => 'Escribe el nombre del cliente.',
            'client_name.max' => 'El nombre del cliente es muy largo, usa máximo 150 caracteres.',
            'client_phone.max' => 'El teléfono es muy largo, usa máximo 30 caracteres.',
            'client_phone.regex' => 'El teléfono solo puede llevar números, espacios y los signos + - ( ).',
            'client_email.email' => 'Revisa el correo, parece que no es válido (por ejemplo, nombre@correo.com).',
            'client_email.max' => 'El correo es muy largo, usa máximo 255 caracteres.',
            'event_name.required' => 'Escribe el nombre del evento, por ejemplo «Boda Familia López».',
            'event_name.max' => 'El nombre del evento es muy largo, usa máximo 150 caracteres.',
            'event_date.required' => 'Elige la fecha del evento.',
            'event_date.date_format' => 'La fecha del evento no es válida.',
            'start_time.required' => 'Elige la hora de inicio.',
            'start_time.date_format' => 'La hora de inicio no es válida. Usa el formato 14:00.',
            'end_time.required' => 'Elige la hora de fin.',
            'end_time.date_format' => 'La hora de fin no es válida. Usa el formato 22:00.',
            'end_time.after' => 'La hora de fin debe ser posterior a la hora de inicio.',
            'guests_count.integer' => 'El número de invitados debe ser un número entero.',
            'guests_count.min' => 'El número de invitados debe ser de al menos 1.',
            'guests_count.max' => 'El número de invitados es demasiado alto. Revisa el número.',
            'total_amount.required' => 'Escribe el total del evento.',
            'total_amount.numeric' => 'El total debe ser un número, por ejemplo 8000 o 8000.50.',
            'total_amount.decimal' => 'El total solo puede tener hasta 2 decimales.',
            'total_amount.gt' => 'El total debe ser mayor a $0.00.',
            'total_amount.max' => 'El total es demasiado alto. Revisa el monto.',
            'notes.max' => 'Las notas son muy largas, usa máximo 2,000 caracteres.',
        ];
    }
}
