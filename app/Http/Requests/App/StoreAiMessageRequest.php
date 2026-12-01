<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\AiConversationChannel;
use App\Models\AiConversation;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreAiMessageRequest extends FormRequest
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
            'message' => ['required', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('message'))) {
            $this->merge(['message' => trim($this->input('message'))]);
        }
    }

    /**
     * Only active conversations accept messages: handed-off ones belong to a person now.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var AiConversation $conversation */
                $conversation = $this->route('conversation');

                // Only the team's own assistant is written from the panel: the other chats belong to real people.
                if ($conversation->channel !== AiConversationChannel::Simulator) {
                    $validator->errors()->add('message', __($conversation->channel === AiConversationChannel::Telegram ? 'telegram.cannot_write_from_panel' : 'whatsapp.cannot_write_from_panel'));

                    return;
                }

                if (! $conversation->status->acceptsMessages()) {
                    $validator->errors()->add('message', __('ai.conversation_not_active'));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'message.required' => __('ai.message_required'),
            'message.max' => __('ai.message_max'),
        ];
    }
}
