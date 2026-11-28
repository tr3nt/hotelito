<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\SupplyStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Any role of the hotel can report how much is left of a supply.
 */
class UpdateSupplyStatusRequest extends FormRequest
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
            'status' => ['required', Rule::enum(SupplyStatus::class)],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('notes'))) {
            $this->merge(['notes' => trim($this->input('notes'))]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Elige cuánto queda: suficiente, por terminarse o agotado.',
            'status.enum' => 'El estado elegido no es válido. Elige uno de la lista.',
            'notes.max' => 'La nota es muy larga, usa máximo 255 caracteres.',
        ];
    }
}
