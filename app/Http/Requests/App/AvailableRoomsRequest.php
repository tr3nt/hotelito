<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Rules\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class AvailableRoomsRequest extends FormRequest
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
            'check_in_date' => ['required', 'date_format:Y-m-d'],
            'check_out_date' => ['required', 'date_format:Y-m-d', 'after:check_in_date'],
            'ignore_reservation_id' => ['nullable', 'integer', TenantRule::exists('reservations', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'check_in_date.required' => 'Elige la fecha de entrada.',
            'check_in_date.date_format' => 'La fecha de entrada no es válida.',
            'check_out_date.required' => 'Elige la fecha de salida.',
            'check_out_date.date_format' => 'La fecha de salida no es válida.',
            'check_out_date.after' => 'La fecha de salida debe ser posterior a la de entrada.',
            'ignore_reservation_id.exists' => 'La reserva indicada no existe en tu hotel.',
        ];
    }
}
