<?php

declare(strict_types=1);

namespace App\Services\PublicApi;

/**
 * The hotel a request without a signed-in user is working for (the public API).
 *
 * It is set only by `ResolveHotelFromPublicApiKey` from a verified API key, never from request input, and it
 * feeds `HotelScope` and `BelongsToHotel`, so every tenant model is filtered by the hotel automatically.
 */
class TenantContext
{
    private ?int $hotelId = null;

    public function set(int $hotelId): void
    {
        $this->hotelId = $hotelId;
    }

    public function clear(): void
    {
        $this->hotelId = null;
    }

    public function hotelId(): ?int
    {
        return $this->hotelId;
    }
}
