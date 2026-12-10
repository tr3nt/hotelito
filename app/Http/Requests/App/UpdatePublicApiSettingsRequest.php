<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePublicApiSettingsRequest extends FormRequest
{
    private const MAX_ORIGINS = 20;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Origins are compared in lowercase and without a trailing slash, so they are saved that way.
     */
    protected function prepareForValidation(): void
    {
        $origins = $this->input('allowed_web_origins');

        if (is_array($origins)) {
            $this->merge([
                'allowed_web_origins' => array_values(array_unique(array_map(
                    fn (mixed $origin): mixed => is_string($origin) ? strtolower(rtrim(trim($origin), '/')) : $origin,
                    $origins,
                ))),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'public_api_enabled' => ['sometimes', 'boolean'],
            'allowed_web_origins' => ['sometimes', 'nullable', 'array', 'max:'.self::MAX_ORIGINS],
            // Scheme, host and optional port only: that is exactly what a browser sends in `Origin`.
            'allowed_web_origins.*' => ['string', 'max:255', 'regex:#^https?://[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d{1,5})?$#'],
        ];
    }

    /**
     * Turning the integration on needs a key to turn on.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var User $user */
                $user = $this->user();

                if ($this->boolean('public_api_enabled') && $user->hotel->public_api_key_hash === null) {
                    $validator->errors()->add('public_api_enabled', __('public-api.settings.key_required'));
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
            'public_api_enabled.boolean' => __('public-api.settings.enabled_invalid'),
            'allowed_web_origins.array' => __('public-api.settings.origins_invalid'),
            'allowed_web_origins.max' => __('public-api.settings.origins_max', ['max' => self::MAX_ORIGINS]),
            'allowed_web_origins.*.string' => __('public-api.settings.origin_invalid'),
            'allowed_web_origins.*.max' => __('public-api.settings.origin_invalid'),
            'allowed_web_origins.*.regex' => __('public-api.settings.origin_invalid'),
        ];
    }
}
