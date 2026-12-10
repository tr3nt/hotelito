<?php

declare(strict_types=1);

namespace App\Actions\PublicApi;

use App\Actions\Guests\FindOrCreateGuestAction;
use App\Models\Guest;
use App\Models\Hotel;

/**
 * Finds or creates the guest of the hotel for a person who typed one full name on the website.
 * Phone and email decide whether it is an existing guest (see FindOrCreateGuestAction), never the name.
 */
class ResolvePublicGuestAction
{
    public function __construct(private FindOrCreateGuestAction $findOrCreateGuest) {}

    public function handle(Hotel $hotel, string $fullName, string $phone, ?string $email): Guest
    {
        [$firstName, $lastName] = $this->splitName($fullName);

        return $this->findOrCreateGuest->handle($hotel, $firstName, $lastName, $phone, $email);
    }

    /**
     * Splits a Mexican full name: with four or more words the first two are the given names
     * ("Ana Sofía Ramírez Cruz"), otherwise the first one is ("Juan Pérez López").
     *
     * @return array{0: string, 1: string}
     */
    private function splitName(string $fullName): array
    {
        $words = preg_split('/\s+/', trim($fullName), -1, PREG_SPLIT_NO_EMPTY) ?: [''];
        $givenNames = count($words) >= 4 ? 2 : 1;

        return [
            implode(' ', array_slice($words, 0, $givenNames)),
            implode(' ', array_slice($words, $givenNames)),
        ];
    }
}
