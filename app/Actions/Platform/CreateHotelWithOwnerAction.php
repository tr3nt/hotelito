<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Enums\UserRole;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateHotelWithOwnerAction
{
    /**
     * Onboard a client in one step: the hotel and its first owner, or nothing at all.
     *
     * @param  array{name: string, city: string, state: string, plan: string, subscription_ends_at?: string|null, phone?: string|null, email?: string|null, owner_name: string, owner_email: string, owner_password: string}  $data
     */
    public function handle(array $data): Hotel
    {
        return DB::transaction(function () use ($data): Hotel {
            $hotel = Hotel::create([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['name']),
                'city' => $data['city'],
                'state' => $data['state'],
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'timezone' => 'America/Mexico_City',
                'currency' => 'MXN',
                'plan' => $data['plan'],
                'subscription_ends_at' => $data['subscription_ends_at'] ?? null,
                'is_active' => true,
            ]);

            $owner = new User([
                'name' => $data['owner_name'],
                'email' => $data['owner_email'],
                'password' => $data['owner_password'],
            ]);
            $owner->hotel_id = $hotel->id;
            $owner->role = UserRole::Owner;
            $owner->is_active = true;
            $owner->save();

            return $hotel->load('owner');
        });
    }

    /**
     * "Hotel Vista Azul" becomes "hotel-vista-azul"; if it is taken, "hotel-vista-azul-2", and so on.
     */
    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'hotel';
        $slug = $base;
        $suffix = 2;

        while (Hotel::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
