<?php

declare(strict_types=1);

namespace App\Http\Requests\PublicApi;

class ListPublicSpacesRequest extends PublicApiRequest
{
    /**
     * Date and times only make sense together: availability needs the whole time slot.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'event_date' => ['nullable', 'required_with:start_time,end_time', 'date_format:Y-m-d', 'after_or_equal:'.$this->today()],
            'start_time' => ['nullable', 'required_with:event_date,end_time', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_with:event_date,start_time', 'date_format:H:i', 'after:start_time'],
            'guests_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'event_date.required_with' => 'Indica la fecha del evento junto con el horario.',
            'event_date.date_format' => 'La fecha del evento debe tener el formato AAAA-MM-DD.',
            'event_date.after_or_equal' => 'La fecha del evento no puede ser anterior a hoy.',
            'start_time.required_with' => 'Indica la hora de inicio junto con la fecha y la hora de fin.',
            'start_time.date_format' => 'La hora de inicio debe tener el formato HH:MM, por ejemplo 14:00.',
            'end_time.required_with' => 'Indica la hora de fin junto con la fecha y la hora de inicio.',
            'end_time.date_format' => 'La hora de fin debe tener el formato HH:MM, por ejemplo 22:00.',
            'end_time.after' => 'La hora de fin debe ser posterior a la hora de inicio.',
            'guests_count.integer' => 'El número de invitados debe ser un número entero.',
            'guests_count.min' => 'El número de invitados debe ser de al menos 1.',
            'guests_count.max' => 'El número de invitados es demasiado alto. Revisa el número.',
        ];
    }
}
