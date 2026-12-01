<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\Permission;
use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StoreTeamMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::ManageTeam->value);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', $this->uniqueEmailRule()],
            'role' => ['required', Rule::enum(UserRole::class)],
            'password' => $this->passwordRules(),
            'telegram_chat_id' => ['nullable', 'string', 'max:20', 'regex:/^[0-9]+$/', $this->uniqueTelegramChatIdRule()],
        ];
    }

    /**
     * Unlike business tables, the email is unique across all hotels: people sign in with it and there are no subdomains.
     */
    protected function uniqueEmailRule(): Unique
    {
        return Rule::unique('users', 'email');
    }

    /**
     * A Telegram chat identifies one person of the hotel: it cannot be linked to two members. Another hotel may use
     * the same one, because the bot of each hotel only looks inside its own team.
     */
    protected function uniqueTelegramChatIdRule(): Unique
    {
        return Rule::unique('users', 'telegram_chat_id')->where('hotel_id', $this->user()->hotel_id);
    }

    /**
     * @return array<int, string>
     */
    protected function passwordRules(): array
    {
        return ['required', 'string', 'min:8', 'max:255'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Escribe el nombre de la persona.',
            'name.max' => 'El nombre es muy largo, usa máximo 255 caracteres.',
            'email.required' => 'Escribe el correo electrónico. Lo usará para iniciar sesión.',
            'email.email' => 'Revisa el correo, parece que no es válido (por ejemplo, nombre@correo.com).',
            'email.max' => 'El correo es muy largo, usa máximo 255 caracteres.',
            'email.unique' => 'Ese correo ya está registrado en Hotelito. Usa otro correo.',
            'role.required' => 'Elige el rol de la persona.',
            'role.enum' => 'El rol elegido no es válido. Elige uno de la lista.',
            'password.required' => 'Escribe una contraseña temporal.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.max' => 'La contraseña es muy larga, usa máximo 255 caracteres.',
            'telegram_chat_id.regex' => __('telegram.validation.chat_id_format'),
            'telegram_chat_id.max' => __('telegram.validation.chat_id_format'),
            'telegram_chat_id.unique' => __('telegram.validation.chat_id_unique'),
        ];
    }
}
