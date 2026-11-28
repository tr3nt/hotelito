<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'token.required' => 'El enlace no es válido. Solicita uno nuevo para restablecer tu contraseña.',
            'email.required' => 'Escribe tu correo electrónico.',
            'email.email' => 'Revisa tu correo, parece que le falta algo (por ejemplo, nombre@correo.com).',
            'password.required' => 'Escribe tu nueva contraseña.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.max' => 'La contraseña es muy larga, usa máximo 255 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden. Escríbelas otra vez.',
        ];
    }
}
