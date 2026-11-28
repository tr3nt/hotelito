<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed two demo hotels with one owner each. Intended for `php artisan migrate:fresh --seed`.
     * Local development only: every user gets the password "password".
     */
    public function run(): void
    {
        $posada = Hotel::query()->firstOrCreate(
            ['slug' => 'posada-los-arcos'],
            [
                'name' => 'Posada Los Arcos',
                'city' => 'Real de Catorce',
                'state' => 'San Luis Potosí',
            ],
        );

        $casa = Hotel::query()->firstOrCreate(
            ['slug' => 'casa-bugambilia'],
            [
                'name' => 'Hotel Boutique Casa Bugambilia',
                'city' => 'San Miguel de Allende',
                'state' => 'Guanajuato',
            ],
        );

        $this->createOwner($posada, 'María Hernández', 'maria@posadalosarcos.mx');
        $this->createOwner($casa, 'Carlos Ramírez', 'carlos@casabugambilia.mx');
    }

    private function createOwner(Hotel $hotel, string $name, string $email): void
    {
        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        User::factory()
            ->for($hotel)
            ->role(UserRole::Owner)
            ->create(['name' => $name, 'email' => $email]);
    }
}
