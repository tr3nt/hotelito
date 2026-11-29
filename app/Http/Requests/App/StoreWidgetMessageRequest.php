<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A message typed in the floating AI assistant. Without `conversation_id` it goes to the hotel's active
 * conversation, or to a new one when there is none.
 */
class StoreWidgetMessageRequest extends FormRequest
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
            'content' => ['required', 'string', 'max:1000'],
            'conversation_id' => ['nullable', 'integer'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('content'))) {
            $this->merge(['content' => trim($this->input('content'))]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content.required' => __('ai.message_required'),
            'content.max' => __('ai.message_max'),
            'conversation_id.integer' => __('ai.conversation_not_active'),
        ];
    }
}
