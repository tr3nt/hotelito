<?php

declare(strict_types=1);

namespace App\Http\Requests\PublicApi;

class AvailabilityRequest extends PublicApiRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $lastCheckOut = $this->lastCheckOut();

        return [
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->today()],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in', ...($lastCheckOut === null ? [] : ['before_or_equal:'.$lastCheckOut])],
            'guests' => ['nullable', 'integer', 'min:1', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'check_in.required' => 'Indica la fecha de entrada.',
            'check_in.date_format' => 'La fecha de entrada debe tener el formato AAAA-MM-DD.',
            'check_in.after_or_equal' => 'La fecha de entrada no puede ser anterior a hoy.',
            'check_out.required' => 'Indica la fecha de salida.',
            'check_out.date_format' => 'La fecha de salida debe tener el formato AAAA-MM-DD.',
            'check_out.after' => 'La fecha de salida debe ser posterior a la de entrada.',
            'check_out.before_or_equal' => __('public-api.max_stay', ['nights' => self::MAX_NIGHTS]),
            'guests.integer' => 'El número de personas debe ser un número entero.',
            'guests.min' => 'El número de personas debe ser de al menos 1.',
            'guests.max' => 'El número de personas no puede ser mayor a 20.',
        ];
    }
}
