<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\HotelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The tenant. It does not use BelongsToHotel because it is the owner of the scope.
 */
#[Fillable([
    'name',
    'slug',
    'city',
    'state',
    'address',
    'phone',
    'whatsapp',
    'email',
    'timezone',
    'check_in_time',
    'check_out_time',
    'default_deposit_percent',
    'cancellation_policy',
    'house_rules',
    'currency',
    'is_active',
])]
class Hotel extends Model
{
    /** @use HasFactory<HotelFactory> */
    use HasFactory;

    /**
     * Time zones of Mexico a hotel can choose, with a label that says which cities they cover.
     *
     * @var array<string, string>
     */
    public const MEXICAN_TIMEZONES = [
        'America/Mexico_City' => 'Centro — CDMX, Guadalajara, Puebla',
        'America/Monterrey' => 'Noreste — Monterrey, Saltillo',
        'America/Cancun' => 'Sureste — Cancún, Riviera Maya',
        'America/Mazatlan' => 'Pacífico — Mazatlán, La Paz',
        'America/Hermosillo' => 'Sonora — Hermosillo',
        'America/Tijuana' => 'Noroeste — Tijuana, Ensenada',
    ];

    /**
     * Default attribute values, mirroring the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'check_in_time' => '15:00',
        'check_out_time' => '12:00',
    ];

    /**
     * Time zones as options for select inputs in the frontend.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function timezoneOptions(): array
    {
        return array_map(
            fn (string $timezone, string $label): array => ['value' => $timezone, 'label' => $label],
            array_keys(self::MEXICAN_TIMEZONES),
            array_values(self::MEXICAN_TIMEZONES),
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'default_deposit_percent' => 'integer',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * The current date in the hotel's own time zone, at the start of the day.
     */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone)->startOfDay();
    }
}
