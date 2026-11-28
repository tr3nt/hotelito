<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\RoomStatus;
use App\Enums\UserRole;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\RoomType;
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

        $this->seedPosadaRooms($posada);
        $this->seedCasaRooms($casa);
    }

    private function seedPosadaRooms(Hotel $hotel): void
    {
        $standard = $this->createRoomType($hotel, [
            'name' => 'Habitación Estándar',
            'description' => 'Habitación cómoda y luminosa con baño privado y ventilador.',
            'base_price' => 950,
            'max_guests' => 2,
            'bed_configuration' => '1 cama matrimonial',
        ]);
        $suite = $this->createRoomType($hotel, [
            'name' => 'Suite Los Arcos',
            'description' => 'Suite amplia con sala, terraza y vista a los arcos del pueblo.',
            'base_price' => 1650,
            'max_guests' => 4,
            'bed_configuration' => '1 cama King y 1 sofá cama',
        ]);

        $this->createRoom($hotel, $standard, '101', 'Planta baja', RoomStatus::Available);
        $this->createRoom($hotel, $standard, '102', 'Planta baja', RoomStatus::Cleaning);
        $this->createRoom($hotel, $standard, '103', 'Planta baja', RoomStatus::Available);
        $this->createRoom($hotel, $suite, '201', 'Primer piso', RoomStatus::Maintenance, 'Revisar la fuga de la regadera.');
        $this->createRoom($hotel, $suite, '202', 'Primer piso', RoomStatus::Available);
    }

    private function seedCasaRooms(Hotel $hotel): void
    {
        $junior = $this->createRoomType($hotel, [
            'name' => 'Junior Suite Talavera',
            'description' => 'Decorada con talavera de Puebla, con balcón hacia el jardín.',
            'base_price' => 2200,
            'max_guests' => 2,
            'bed_configuration' => '1 cama King',
        ]);
        $master = $this->createRoomType($hotel, [
            'name' => 'Master Suite Bugambilia',
            'description' => 'Nuestra suite principal, con tina de hidromasaje y terraza privada.',
            'base_price' => 3400,
            'max_guests' => 3,
            'bed_configuration' => '1 cama King y 1 cama individual',
        ]);

        // Room "101" also exists in Posada Los Arcos: names only need to be unique within a hotel.
        $this->createRoom($hotel, $junior, '101', 'Planta baja', RoomStatus::Available);
        $this->createRoom($hotel, $junior, '102', 'Planta baja', RoomStatus::Cleaning);
        $this->createRoom($hotel, $master, '201', 'Primer piso', RoomStatus::Available);
        $this->createRoom($hotel, $master, '202', 'Primer piso', RoomStatus::OutOfService, 'Cerrada por remodelación.');
    }

    /**
     * @param  array{name: string, description: string, base_price: int, max_guests: int, bed_configuration: string}  $attributes
     */
    private function createRoomType(Hotel $hotel, array $attributes): RoomType
    {
        return RoomType::query()
            ->where('hotel_id', $hotel->id)
            ->where('name', $attributes['name'])
            ->first()
            ?? RoomType::factory()->for($hotel)->create($attributes);
    }

    private function createRoom(
        Hotel $hotel,
        RoomType $roomType,
        string $name,
        string $floor,
        RoomStatus $status,
        ?string $notes = null,
    ): void {
        if (Room::query()->where('hotel_id', $hotel->id)->where('name', $name)->exists()) {
            return;
        }

        Room::factory()->for($hotel)->create([
            'room_type_id' => $roomType->id,
            'name' => $name,
            'floor' => $floor,
            'status' => $status,
            'notes' => $notes,
        ]);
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
