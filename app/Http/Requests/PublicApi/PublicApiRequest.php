<?php

declare(strict_types=1);

namespace App\Http\Requests\PublicApi;

use App\Models\Hotel;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base of the public API requests. The hotel is the one resolved from the API key, never a value sent by the client.
 * Requests that create something also carry a hidden "website" field that only bots fill in.
 */
abstract class PublicApiRequest extends FormRequest
{
    /**
     * The longest stay (in nights) that can be requested online.
     */
    protected const MAX_NIGHTS = 60;

    public function authorize(): bool
    {
        return true;
    }

    public function hotel(): Hotel
    {
        /** @var Hotel */
        return $this->attributes->get('hotel');
    }

    /**
     * Today in the hotel's own time zone, as `Y-m-d`.
     */
    protected function today(): string
    {
        return $this->hotel()->today()->toDateString();
    }

    /**
     * Hidden fields a person never sees; a non-empty value means a bot filled in the form.
     *
     * @return array<string, array<int, string>>
     */
    protected function honeypotRules(): array
    {
        return [
            'website' => ['nullable', 'string', 'max:0'],
            'company_website' => ['nullable', 'string', 'max:0'],
        ];
    }

    /**
     * Trims typed text so a name made of spaces is not accepted.
     *
     * @param  list<string>  $fields
     */
    protected function trimFields(array $fields): void
    {
        foreach ($fields as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    /**
     * Last check-out accepted for a check-in, or null when the check-in is not a valid date yet.
     */
    protected function lastCheckOut(): ?string
    {
        $checkIn = $this->input('check_in');

        if (! is_string($checkIn) || ! CarbonImmutable::canBeCreatedFromFormat($checkIn, 'Y-m-d')) {
            return null;
        }

        return CarbonImmutable::createFromFormat('Y-m-d', $checkIn)->addDays(self::MAX_NIGHTS)->toDateString();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('public-api.attributes');
    }

    /**
     * @return array<string, string>
     */
    protected function honeypotMessages(): array
    {
        return [
            'website.string' => __('public-api.honeypot'),
            'website.max' => __('public-api.honeypot'),
            'company_website.string' => __('public-api.honeypot'),
            'company_website.max' => __('public-api.honeypot'),
        ];
    }
}
