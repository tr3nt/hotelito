<?php

declare(strict_types=1);

namespace App\Rules;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use LogicException;

/**
 * Validation helpers that scope `unique` and `exists` to the authenticated user's hotel.
 *
 * Use these instead of Rule::unique() / Rule::exists() for any business table.
 */
final class TenantRule
{
    public static function unique(string $table, string $column = 'NULL'): Unique
    {
        return Rule::unique($table, $column)->where('hotel_id', self::hotelId());
    }

    public static function exists(string $table, string $column = 'NULL'): Exists
    {
        return Rule::exists($table, $column)->where('hotel_id', self::hotelId());
    }

    private static function hotelId(): int
    {
        $hotelId = Auth::user()?->hotel_id;

        if ($hotelId === null) {
            throw new LogicException('TenantRule requires an authenticated user that belongs to a hotel.');
        }

        return $hotelId;
    }
}
