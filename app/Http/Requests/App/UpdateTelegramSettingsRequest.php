<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Connection of the hotel with its Telegram bot. The hotel is always the one of the signed-in owner.
 */
class UpdateTelegramSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::ManageSettings->value);
    }

    /**
     * An empty token means "keep the saved one".
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'telegram_enabled' => ['required', 'boolean'],
            'telegram_bot_token' => ['nullable', 'string', 'max:200', 'regex:/^[0-9]{5,15}:[A-Za-z0-9_-]{20,}$/'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('telegram_bot_token'))) {
            $this->merge(['telegram_bot_token' => trim($this->input('telegram_bot_token'))]);
        }
    }

    /**
     * To turn the bot on, the hotel needs a token (the saved one or a new one).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || ! $this->boolean('telegram_enabled')) {
                    return;
                }

                /** @var User $user */
                $user = $this->user();

                if (! $this->filled('telegram_bot_token') && blank($user->hotel->telegram_bot_token)) {
                    $validator->errors()->add('telegram_bot_token', __('telegram.validation.token_required'));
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
            'telegram_enabled.required' => __('telegram.validation.enabled_required'),
            'telegram_enabled.boolean' => __('telegram.validation.enabled_required'),
            'telegram_bot_token.regex' => __('telegram.validation.token_format'),
            'telegram_bot_token.max' => __('telegram.validation.token_max'),
        ];
    }
}
