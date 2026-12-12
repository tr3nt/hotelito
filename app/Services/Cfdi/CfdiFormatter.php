<?php

declare(strict_types=1);

namespace App\Services\Cfdi;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Formats the values of a CFDI for people in Mexico: dates as DD/MM/AAAA and money as $1,250.00.
 */
final class CfdiFormatter
{
    public function money(?string $amount): string
    {
        return '$'.number_format((float) $amount, 2);
    }

    public function moneyWithCurrency(?string $amount, ?string $currency): string
    {
        return $this->money($amount).' '.($currency ?? 'MXN');
    }

    /**
     * `2026-12-10T14:30:00` → `10/12/2026 14:30:00`. A value that is not a date is shown as it came.
     */
    public function dateTime(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        try {
            return CarbonImmutable::parse($value)->format('d/m/Y H:i:s');
        } catch (Throwable) {
            return $value;
        }
    }

    /**
     * Quantities keep the decimals the issuer wrote, without trailing zeros (`2.000000` → `2`).
     */
    public function quantity(?string $value): string
    {
        if (! is_numeric($value)) {
            return (string) $value;
        }

        return rtrim(rtrim(number_format((float) $value, 6, '.', ','), '0'), '.');
    }

    /**
     * Tax rate for display: `0.160000` → `16%`.
     */
    public function percentage(?string $percentage): string
    {
        return $percentage === null ? '' : $percentage.'%';
    }

    /**
     * A long text (a seal, the original string) cut in lines of a fixed width, because a single word with no
     * spaces would run out of the page.
     *
     * @return list<string>
     */
    public function lines(?string $text, int $width = 100): array
    {
        return $text === null || $text === '' ? [] : str_split($text, $width);
    }
}
