<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreHotelRequest extends FormRequest
{
    private const PHONE_FORMAT = '/^[0-9+().\-\s]+$/';

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user?->isSuperadmin() === true;
    }

    /**
     * The owner's email is unique across the whole platform: people sign in with it.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:'.self::PHONE_FORMAT],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'plan' => ['required', Rule::enum(SubscriptionPlan::class)],
            'subscription_ends_at' => ['nullable', 'date_format:Y-m-d'],
            'owner_name' => ['required', 'string', 'max:255'],
            'owner_email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'owner_password' => ['required', 'string', 'min:8', 'max:255'],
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
            'city.required' => 'Escribe la ciudad del hotel.',
            'city.max' => 'La ciudad es muy larga, usa máximo 100 caracteres.',
            'state.required' => 'Escribe el estado del hotel.',
            'state.max' => 'El estado es muy largo, usa máximo 100 caracteres.',
            'phone.regex' => 'El teléfono solo puede llevar números, espacios y los signos + - ( ).',
            'phone.max' => 'El teléfono es muy largo, usa máximo 30 caracteres.',
            'email.email' => 'Revisa el correo del hotel, parece que no es válido (por ejemplo, contacto@tuhotel.com).',
            'email.max' => 'El correo del hotel es muy largo, usa máximo 255 caracteres.',
            'plan.required' => 'Elige el plan del hotel.',
            'plan.enum' => 'El plan elegido no es válido. Elige uno de la lista.',
            'subscription_ends_at.date_format' => 'La fecha de vencimiento no es válida.',
            'owner_name.required' => 'Escribe el nombre del dueño.',
            'owner_name.max' => 'El nombre del dueño es muy largo, usa máximo 255 caracteres.',
            'owner_email.required' => 'Escribe el correo del dueño. Lo usará para iniciar sesión.',
            'owner_email.email' => 'Revisa el correo del dueño, parece que no es válido (por ejemplo, nombre@correo.com).',
            'owner_email.max' => 'El correo del dueño es muy largo, usa máximo 255 caracteres.',
            'owner_email.unique' => 'Ese correo ya está registrado en Hotelito. Usa otro correo.',
            'owner_password.required' => 'Escribe una contraseña inicial para el dueño.',
            'owner_password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'owner_password.max' => 'La contraseña es muy larga, usa máximo 255 caracteres.',
        ];
    }
}
