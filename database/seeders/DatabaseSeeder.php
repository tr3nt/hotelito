<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Enums\RoomStatus;
use App\Enums\UserRole;
use App\Models\Guest;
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

        $this->seedPosadaGuests($posada);
        $this->seedCasaGuests($casa);
    }

    private function seedPosadaGuests(Hotel $hotel): void
    {
        $guests = [
            [
                'first_name' => 'Ana Sofía',
                'last_name' => 'Ramírez Cruz',
                'email' => 'ana.ramirez@example.com',
                'phone' => '55 4821 7390',
                'document_type' => DocumentType::Ine,
                'document_number' => '1234567890123',
                'city' => 'Ciudad de México',
                'is_vip' => true,
                'notes' => 'Viene cada Semana Santa. Prefiere habitación en planta baja y es alérgica a las plumas.',
            ],
            [
                'first_name' => 'Jorge Luis',
                'last_name' => 'Treviño Garza',
                'email' => 'jorge.trevino@example.com',
                'phone' => '81 1534 9028',
                'document_type' => DocumentType::DriversLicense,
                'document_number' => 'NLE48210937',
                'city' => 'Monterrey',
                'is_vip' => true,
                'notes' => 'Llega en fin de semana con su familia. Siempre pide una cama extra y estacionamiento.',
            ],
            [
                'first_name' => 'Mariana',
                'last_name' => 'López Hernández',
                'email' => 'mariana.lopez@example.com',
                'phone' => '33 2750 4416',
                'document_type' => DocumentType::Ine,
                'document_number' => '9876543210987',
                'city' => 'Guadalajara',
                'is_vip' => false,
                'notes' => null,
            ],
            [
                'first_name' => 'Ricardo',
                'last_name' => 'Medina Ortiz',
                'email' => null,
                'phone' => '55 3092 1175',
                'document_type' => DocumentType::Ine,
                'document_number' => '4567891230456',
                'city' => 'Ciudad de México',
                'is_vip' => false,
                'notes' => 'Prefiere habitación tranquila, lejos de la calle.',
            ],
            [
                'first_name' => 'Fernanda',
                'last_name' => 'Villaseñor Díaz',
                'email' => 'fer.villasenor@example.com',
                'phone' => '33 1846 6021',
                'document_type' => null,
                'document_number' => null,
                'city' => 'Guadalajara',
                'is_vip' => false,
                'notes' => 'Viaja con su perro pequeño.',
            ],
            [
                'first_name' => 'Héctor',
                'last_name' => 'Salinas Pérez',
                'email' => 'hector.salinas@example.com',
                'phone' => '81 9023 5547',
                'document_type' => DocumentType::Ine,
                'document_number' => '3216549870321',
                'city' => 'Monterrey',
                'is_vip' => false,
                'notes' => null,
            ],
        ];

        foreach ($guests as $attributes) {
            $this->createGuest($hotel, $attributes);
        }
    }

    private function seedCasaGuests(Hotel $hotel): void
    {
        $guests = [
            [
                'first_name' => 'Emily',
                'last_name' => 'Carter',
                'email' => 'emily.carter@example.com',
                'phone' => '+1 512 555 0148',
                'document_type' => DocumentType::Passport,
                'document_number' => '563218904',
                'country' => 'Estados Unidos',
                'city' => 'Austin',
                'is_vip' => true,
                'notes' => 'Habla poco español. Le gusta el desayuno vegetariano y la Master Suite.',
            ],
            [
                'first_name' => 'Jean-Luc',
                'last_name' => 'Moreau',
                'email' => 'jl.moreau@example.com',
                'phone' => '+33 6 12 34 56 78',
                'document_type' => DocumentType::Passport,
                'document_number' => '19AB45678',
                'country' => 'Francia',
                'city' => 'Lyon',
                'is_vip' => false,
                'notes' => 'Aficionado al vino. Preguntar por recomendaciones de viñedos.',
            ],
            [
                'first_name' => 'Valeria',
                'last_name' => 'Ortega Sánchez',
                'email' => 'valeria.ortega@example.com',
                'phone' => '442 215 8830',
                'document_type' => DocumentType::Ine,
                'document_number' => '7418529630741',
                'city' => 'Querétaro',
                'is_vip' => true,
                'notes' => 'Celebra su aniversario cada año. Dejar flores y una botella de vino espumoso.',
            ],
            [
                'first_name' => 'Diego',
                'last_name' => 'Fuentes Rangel',
                'email' => 'diego.fuentes@example.com',
                'phone' => '55 7264 0913',
                'document_type' => DocumentType::DriversLicense,
                'document_number' => 'CDMX70215648',
                'city' => 'Ciudad de México',
                'is_vip' => false,
                'notes' => null,
            ],
            [
                'first_name' => 'Hannah',
                'last_name' => 'Müller',
                'email' => 'hannah.mueller@example.com',
                'phone' => '+49 151 2345 6789',
                'document_type' => DocumentType::Passport,
                'document_number' => 'C01X00T47',
                'country' => 'Alemania',
                'city' => 'Múnich',
                'is_vip' => false,
                'notes' => 'Viaja sola. Prefiere habitación con luz natural.',
            ],
        ];

        foreach ($guests as $attributes) {
            $this->createGuest($hotel, $attributes);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createGuest(Hotel $hotel, array $attributes): void
    {
        $alreadyExists = Guest::query()
            ->where('hotel_id', $hotel->id)
            ->where('first_name', $attributes['first_name'])
            ->where('last_name', $attributes['last_name'])
            ->exists();

        if (! $alreadyExists) {
            Guest::factory()->for($hotel)->create($attributes);
        }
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
