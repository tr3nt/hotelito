<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAiInstructionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::ManageSettings->value);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'ai_instructions' => ['nullable', 'string', 'max:3000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ai_instructions.max' => __('ai.instructions_max'),
        ];
    }
}
