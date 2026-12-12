<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class PreviewCfdiRequest extends FormRequest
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
            'xml' => ['required', 'file', 'extensions:xml', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'xml.required' => __('cfdi.xml_required'),
            'xml.file' => __('cfdi.xml_file'),
            'xml.extensions' => __('cfdi.xml_extension'),
            'xml.max' => __('cfdi.xml_max'),
            'xml.uploaded' => __('cfdi.xml_uploaded'),
        ];
    }
}
