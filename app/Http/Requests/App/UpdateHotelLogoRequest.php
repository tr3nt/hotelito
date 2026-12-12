<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class UpdateHotelLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * SVG is not allowed on purpose: it can carry scripts. `image` already rejects it and `mimes` checks the real type.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'logo.required' => 'Elige la imagen del logo.',
            'logo.image' => 'El logo debe ser una imagen PNG, JPG o WebP.',
            'logo.mimes' => 'El logo debe ser una imagen PNG, JPG o WebP.',
            'logo.max' => 'El logo pesa demasiado. Usa una imagen de máximo 2 MB.',
            'logo.uploaded' => 'No pudimos subir la imagen. Revisa que pese menos de 2 MB e inténtalo de nuevo.',
        ];
    }
}
