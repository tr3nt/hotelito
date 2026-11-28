<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\Permission;
use App\Models\Hotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Only the fields below are accepted. The hotel itself always comes from the authenticated user,
 * so there is no hotel id, slug or active flag to send.
 */
class UpdateHotelSettingsRequest extends FormRequest
{
    private const PHONE_FORMAT = '/^[0-9+().\-\s]+$/';

    public function authorize(): bool
    {
        return $this->user()->can(Permission::ManageSettings->value);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:'.self::PHONE_FORMAT],
            'whatsapp' => ['nullable', 'string', 'max:30', 'regex:'.self::PHONE_FORMAT],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'timezone' => ['required', 'string', Rule::in(array_keys(Hotel::MEXICAN_TIMEZONES))],
            'check_in_time' => ['required', 'date_format:H:i'],
            'check_out_time' => ['required', 'date_format:H:i'],
            'default_deposit_percent' => ['nullable', 'integer', 'between:0,100'],
            'cancellation_policy' => ['nullable', 'string', 'max:2000'],
            'house_rules' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Escribe el nombre del hotel.',
            'name.max' => 'El nombre es muy largo, usa máximo 120 caracteres.',
            'address.max' => 'La dirección es muy larga, usa máximo 255 caracteres.',
            'city.required' => 'Escribe la ciudad del hotel.',
            'city.max' => 'La ciudad es muy larga, usa máximo 100 caracteres.',
            'state.required' => 'Escribe el estado del hotel.',
            'state.max' => 'El estado es muy largo, usa máximo 100 caracteres.',
            'phone.regex' => 'El teléfono solo puede llevar números, espacios y los signos + - ( ).',
            'phone.max' => 'El teléfono es muy largo, usa máximo 30 caracteres.',
            'whatsapp.regex' => 'El WhatsApp solo puede llevar números, espacios y los signos + - ( ).',
            'whatsapp.max' => 'El WhatsApp es muy largo, usa máximo 30 caracteres.',
            'email.email' => 'Revisa el correo, parece que no es válido (por ejemplo, contacto@tuhotel.com).',
            'email.max' => 'El correo es muy largo, usa máximo 255 caracteres.',
            'timezone.required' => 'Elige la zona horaria del hotel.',
            'timezone.in' => 'La zona horaria elegida no es válida. Elige una de la lista.',
            'check_in_time.required' => 'Indica la hora de check-in.',
            'check_in_time.date_format' => 'La hora de check-in no es válida. Usa el formato de 24 horas, por ejemplo 15:00.',
            'check_out_time.required' => 'Indica la hora de check-out.',
            'check_out_time.date_format' => 'La hora de check-out no es válida. Usa el formato de 24 horas, por ejemplo 12:00.',
            'default_deposit_percent.integer' => 'El anticipo sugerido debe ser un número entero, por ejemplo 30.',
            'default_deposit_percent.between' => 'El anticipo sugerido debe estar entre 0 y 100 por ciento.',
            'cancellation_policy.max' => 'La política de cancelación es muy larga, usa máximo 2,000 caracteres.',
            'house_rules.max' => 'El reglamento es muy largo, usa máximo 2,000 caracteres.',
        ];
    }
}
