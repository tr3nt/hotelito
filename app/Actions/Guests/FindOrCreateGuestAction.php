<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\Hotel;

/**
 * Finds the guest of a hotel that a booking is for, or creates one, so the same person never ends up twice.
 *
 * It looks in this order, always inside the given hotel:
 * 1. The phone number, compared by its last 10 digits (`+52 444 123 4567`, `5214441234567` and `444-123-4567` are the same).
 * 2. The email, ignoring case and spaces.
 * The name is never used to match: two different people can share a name, and they must not be mixed.
 *
 * A guest that is found keeps what it already has; only an empty phone or email is filled with what the booking brings.
 * The hotel is always explicit so it also works without a signed-in user (a WhatsApp chat).
 */
class FindOrCreateGuestAction
{
    public function handle(Hotel $hotel, string $firstName, string $lastName, ?string $phone = null, ?string $email = null): Guest
    {
        $phone = $this->clean($phone);
        $email = $this->clean($email);

        $guest = $this->findByPhone($hotel, $phone) ?? $this->findByEmail($hotel, $email);

        if ($guest !== null) {
            return $this->fillMissingContact($guest, $phone, $email);
        }

        $guest = new Guest([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'phone' => $phone,
            'email' => $email,
        ]);
        $guest->hotel_id = $hotel->id;
        $guest->save();

        return $guest;
    }

    /**
     * Phone numbers are saved as people typed them, so they are compared in PHP after normalizing both sides.
     * One hotel has few guests and only two columns are read.
     */
    private function findByPhone(Hotel $hotel, ?string $phone): ?Guest
    {
        $wanted = Guest::normalizedPhone($phone);

        // Fewer than 10 digits is not a complete number: it identifies nobody.
        if ($wanted === null) {
            return null;
        }

        $id = Guest::query()
            ->where('hotel_id', $hotel->id)
            ->whereNotNull('phone')
            ->orderBy('id')
            ->pluck('phone', 'id')
            ->search(fn (string $stored): bool => Guest::normalizedPhone($stored) === $wanted);

        return $id === false ? null : Guest::query()->where('hotel_id', $hotel->id)->find($id);
    }

    private function findByEmail(Hotel $hotel, ?string $email): ?Guest
    {
        if ($email === null) {
            return null;
        }

        return Guest::query()
            ->where('hotel_id', $hotel->id)
            ->whereRaw('LOWER(TRIM(email)) = ?', [Guest::normalizedEmail($email)])
            ->orderBy('id')
            ->first();
    }

    /**
     * Completes only what is empty; data already saved is never overwritten.
     */
    private function fillMissingContact(Guest $guest, ?string $phone, ?string $email): Guest
    {
        if (blank($guest->phone) && $phone !== null) {
            $guest->phone = $phone;
        }

        if (blank($guest->email) && $email !== null) {
            $guest->email = $email;
        }

        if ($guest->isDirty()) {
            $guest->save();
        }

        return $guest;
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : $value;
    }
}
