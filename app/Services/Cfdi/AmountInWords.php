<?php

declare(strict_types=1);

namespace App\Services\Cfdi;

/**
 * An amount of money written in Spanish the way invoices print it: `MIL QUINIENTOS PESOS 00/100 M.N.`
 *
 * It works from the decimal text of the amount (never from a float), so cents never drift.
 */
final class AmountInWords
{
    /** @var list<string> */
    private const UNITS = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE', 'VEINTE', 'VEINTIUNO', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE'];

    /** @var array<int, string> */
    private const TENS = [3 => 'TREINTA', 4 => 'CUARENTA', 5 => 'CINCUENTA', 6 => 'SESENTA', 7 => 'SETENTA', 8 => 'OCHENTA', 9 => 'NOVENTA'];

    /** @var array<int, string> */
    private const HUNDREDS = [1 => 'CIENTO', 2 => 'DOSCIENTOS', 3 => 'TRESCIENTOS', 4 => 'CUATROCIENTOS', 5 => 'QUINIENTOS', 6 => 'SEISCIENTOS', 7 => 'SETECIENTOS', 8 => 'OCHOCIENTOS', 9 => 'NOVECIENTOS'];

    /** @var array<string, array{0: string, 1: string, 2: string}> singular, plural, closing */
    private const CURRENCIES = [
        'MXN' => ['PESO', 'PESOS', 'M.N.'],
        'USD' => ['DÓLAR', 'DÓLARES', 'USD'],
        'EUR' => ['EURO', 'EUROS', 'EUR'],
    ];

    /**
     * @param  string  $amount  Decimal text such as `1500` or `1160.50`.
     * @param  string  $currency  SAT currency code (MXN, USD, EUR…); other codes are printed as they are.
     */
    public static function format(string $amount, string $currency = 'MXN'): string
    {
        [$whole, $cents] = self::split($amount);
        [$singular, $plural, $closing] = self::CURRENCIES[$currency] ?? [$currency, $currency, $currency];

        $words = self::integerToWords($whole);
        // "un millón de pesos": exact millions take "de".
        $needsDe = $whole >= 1_000_000 && $whole % 1_000_000 === 0;
        $noun = $whole === 1 ? $singular : $plural;

        return trim($words.($needsDe ? ' DE' : '').' '.$noun.' '.$cents.'/100 '.$closing);
    }

    /**
     * @return array{0: int, 1: string}
     */
    private static function split(string $amount): array
    {
        $amount = number_format((float) $amount, 2, '.', '');
        [$whole, $cents] = explode('.', ltrim($amount, '-'));

        return [(int) $whole, $cents];
    }

    private static function integerToWords(int $number): string
    {
        if ($number === 0) {
            return 'CERO';
        }

        $parts = [];

        foreach ([1_000_000_000_000 => ['BILLÓN', 'BILLONES'], 1_000_000 => ['MILLÓN', 'MILLONES']] as $scale => [$singular, $plural]) {
            $count = intdiv($number, $scale);

            if ($count > 0) {
                $parts[] = $count === 1 ? 'UN '.$singular : self::belowMillion($count, apocope: true).' '.$plural;
                $number %= $scale;
            }
        }

        $thousands = intdiv($number, 1000);

        if ($thousands > 0) {
            $parts[] = $thousands === 1 ? 'MIL' : self::belowMillion($thousands, apocope: true).' MIL';
            $number %= 1000;
        }

        if ($number > 0) {
            // Always in front of the currency name: "un peso", "treinta y un pesos".
            $parts[] = self::belowThousand($number, apocope: true);
        }

        return implode(' ', $parts);
    }

    /**
     * 1 to 999,999 (used for the group in front of "mil" and "millones").
     */
    private static function belowMillion(int $number, bool $apocope): string
    {
        $thousands = intdiv($number, 1000);
        $rest = $number % 1000;
        $words = [];

        if ($thousands > 0) {
            $words[] = $thousands === 1 ? 'MIL' : self::belowThousand($thousands, apocope: true).' MIL';
        }

        if ($rest > 0) {
            $words[] = self::belowThousand($rest, $apocope);
        }

        return implode(' ', $words);
    }

    /**
     * 1 to 999. Before a noun, "uno" becomes "un" and "veintiuno" becomes "veintiún".
     */
    private static function belowThousand(int $number, bool $apocope): string
    {
        if ($number === 100) {
            return 'CIEN';
        }

        $words = [];
        $hundreds = intdiv($number, 100);
        $rest = $number % 100;

        if ($hundreds > 0) {
            $words[] = self::HUNDREDS[$hundreds];
        }

        if ($rest > 0) {
            $words[] = $rest < 30 ? self::underThirty($rest, $apocope) : self::tens($rest, $apocope);
        }

        return implode(' ', $words);
    }

    private static function underThirty(int $number, bool $apocope): string
    {
        return match (true) {
            $apocope && $number === 1 => 'UN',
            $apocope && $number === 21 => 'VEINTIÚN',
            default => self::UNITS[$number],
        };
    }

    private static function tens(int $number, bool $apocope): string
    {
        $unit = $number % 10;
        $ten = self::TENS[intdiv($number, 10)];

        return $unit === 0 ? $ten : $ten.' Y '.self::underThirty($unit, $apocope);
    }
}
