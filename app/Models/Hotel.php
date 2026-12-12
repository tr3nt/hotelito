<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SubscriptionPlan;
use App\Enums\UserRole;
use Carbon\CarbonImmutable;
use Database\Factories\HotelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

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
    'ai_instructions',
    'whatsapp_enabled',
    'whatsapp_phone_number_id',
    'whatsapp_access_token',
    'telegram_enabled',
    'telegram_bot_token',
    'currency',
    'logo_path',
    'public_api_enabled',
    'allowed_web_origins',
    'plan',
    'subscription_ends_at',
    'is_active',
])]
#[Hidden(['whatsapp_access_token', 'telegram_bot_token', 'telegram_webhook_secret', 'public_api_key_hash'])]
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
        'plan' => 'posada',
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
            'whatsapp_enabled' => 'boolean',
            // Encrypted at rest and hidden from every array or JSON form of the hotel.
            'whatsapp_access_token' => 'encrypted',
            'telegram_enabled' => 'boolean',
            'telegram_bot_token' => 'encrypted',
            'telegram_webhook_secret' => 'encrypted',
            'public_api_enabled' => 'boolean',
            'allowed_web_origins' => 'array',
            'plan' => SubscriptionPlan::class,
            'subscription_ends_at' => 'date:Y-m-d',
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
     * Public URL of the hotel's logo, or null when it has none.
     *
     * @return Attribute<string|null, never>
     */
    protected function logoUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => filled($this->logo_path) ? Storage::disk('public')->url($this->logo_path) : null);
    }

    /**
     * The current date in the hotel's own time zone, at the start of the day.
     */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone)->startOfDay();
    }

    /**
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * @return HasMany<Space, $this>
     */
    public function spaces(): HasMany
    {
        return $this->hasMany(Space::class);
    }

    /**
     * The first owner of the hotel, the person who contracted the service.
     *
     * @return HasOne<User, $this>
     */
    public function owner(): HasOne
    {
        return $this->hasOne(User::class)->ofMany(['id' => 'min'], fn ($query) => $query->where('role', UserRole::Owner->value));
    }

    /**
     * Days until the subscription is due, negative when it is overdue. Null when no date is set.
     */
    public function daysUntilRenewal(): ?int
    {
        if ($this->subscription_ends_at === null) {
            return null;
        }

        // Both are calendar dates: compare them as such, without any time zone shifting the result.
        return (int) CarbonImmutable::parse($this->today()->toDateString())
            ->diffInDays(CarbonImmutable::parse($this->subscription_ends_at->toDateString()), false);
    }
}
