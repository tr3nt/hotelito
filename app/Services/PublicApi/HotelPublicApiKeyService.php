<?php

declare(strict_types=1);

namespace App\Services\PublicApi;

use App\Models\Hotel;
use Illuminate\Support\Str;

/**
 * Creates, rotates and looks up the API key a hotel's website uses to reach the public API.
 *
 * Only the SHA-256 hash and a short visible prefix are stored. The plain key exists once, in the value
 * returned by `rotate()`, so a leaked database does not leak working keys.
 */
class HotelPublicApiKeyService
{
    public const KEY_PREFIX = 'htl_live_';

    private const RANDOM_LENGTH = 40;

    /** `htl_live_` plus the first 4 random characters, e.g. `htl_live_a1b2`. */
    private const VISIBLE_LENGTH = 13;

    /**
     * Generates a new key for the hotel; any previous key stops working right away.
     * The plain key is returned only here and cannot be recovered later.
     */
    public function rotate(Hotel $hotel): string
    {
        $plainKey = self::KEY_PREFIX.Str::random(self::RANDOM_LENGTH);

        $hotel->forceFill([
            'public_api_key_hash' => $this->hash($plainKey),
            'public_api_key_prefix' => substr($plainKey, 0, self::VISIBLE_LENGTH),
        ])->save();

        return $plainKey;
    }

    /**
     * The active hotel that owns the key, or null when the key is unknown or the integration is off.
     */
    public function findHotel(string $plainKey): ?Hotel
    {
        $plainKey = trim($plainKey);

        if ($plainKey === '' || strlen($plainKey) > 100) {
            return null;
        }

        return Hotel::query()
            ->where('public_api_key_hash', $this->hash($plainKey))
            ->where('public_api_enabled', true)
            ->where('is_active', true)
            ->first();
    }

    public function hash(string $plainKey): string
    {
        return hash('sha256', $plainKey);
    }
}
