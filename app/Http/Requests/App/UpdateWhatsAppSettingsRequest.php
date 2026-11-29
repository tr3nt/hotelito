<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Connection of the hotel with the WhatsApp Cloud API. The hotel is always the one of the signed-in owner.
 */
class UpdateWhatsAppSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::ManageSettings->value);
    }

    /**
     * The phone number id is unique across ALL hotels, unlike business tables: every incoming webhook is routed
     * to a hotel by it. An empty access token means "keep the saved one".
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'whatsapp_enabled' => ['required', 'boolean'],
            'whatsapp_phone_number_id' => [
                'nullable',
                'string',
                'max:32',
                'regex:/^[0-9]+$/',
                Rule::unique('hotels', 'whatsapp_phone_number_id')->ignore($user->hotel_id),
            ],
            'whatsapp_access_token' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['whatsapp_phone_number_id', 'whatsapp_access_token'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    /**
     * To turn WhatsApp on, the hotel needs its phone number id and a token (the saved one or a new one).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || ! $this->boolean('whatsapp_enabled')) {
                    return;
                }

                /** @var User $user */
                $user = $this->user();

                if (! $this->filled('whatsapp_phone_number_id')) {
                    $validator->errors()->add('whatsapp_phone_number_id', __('whatsapp.validation.phone_number_id_required'));
                }

                if (! $this->filled('whatsapp_access_token') && blank($user->hotel->whatsapp_access_token)) {
                    $validator->errors()->add('whatsapp_access_token', __('whatsapp.validation.access_token_required'));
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
            'whatsapp_enabled.required' => __('whatsapp.validation.enabled_required'),
            'whatsapp_enabled.boolean' => __('whatsapp.validation.enabled_required'),
            'whatsapp_phone_number_id.regex' => __('whatsapp.validation.phone_number_id_format'),
            'whatsapp_phone_number_id.max' => __('whatsapp.validation.phone_number_id_max'),
            'whatsapp_phone_number_id.unique' => __('whatsapp.validation.phone_number_id_unique'),
            'whatsapp_access_token.max' => __('whatsapp.validation.access_token_max'),
        ];
    }
}
