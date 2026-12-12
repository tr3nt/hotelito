<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

class GenerateCfdiPdfRequest extends PreviewCfdiRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'include_logo' => ['nullable', 'boolean'],
            'accent_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'footer_note' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'include_logo.boolean' => __('cfdi.include_logo_boolean'),
            'accent_color.regex' => __('cfdi.accent_color_regex'),
            'footer_note.string' => __('cfdi.footer_note_string'),
            'footer_note.max' => __('cfdi.footer_note_max'),
        ];
    }
}
