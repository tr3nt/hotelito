<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DocumentType;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\GuestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person who stays, or may stay, at the hotel. `hotel_id` is not fillable.
 * Soft deleted so future reservation history is never broken.
 */
#[Fillable([
    'first_name',
    'last_name',
    'email',
    'phone',
    'document_type',
    'document_number',
    'country',
    'city',
    'is_vip',
    'notes',
    'rfc',
    'business_name',
    'fiscal_zip_code',
    'tax_regime',
    'cfdi_use',
])]
class Guest extends Model
{
    /** @use HasFactory<GuestFactory> */
    use BelongsToHotel, HasFactory, SoftDeletes;

    /**
     * Default attribute values, mirroring the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'country' => 'México',
        'is_vip' => false,
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $guest): void {
            if ($guest->rfc !== null) {
                $guest->rfc = self::normalizeRfc($guest->rfc);
            }
        });

        static::updating(function (self $guest): void {
            if ($guest->isDirty('rfc') && $guest->rfc !== null) {
                $guest->rfc = self::normalizeRfc($guest->rfc);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'is_vip' => 'boolean',
            'rfc' => 'string',
            'business_name' => 'string',
            'fiscal_zip_code' => 'string',
            'tax_regime' => 'string',
            'cfdi_use' => 'string',
        ];
    }

    /**
     * A phone number reduced to what identifies it: only digits, and the last 10 when it has at least 10
     * (so `+52 444 123 4567`, `5214441234567` and `444-123-4567` give the same value).
     * Null when it has fewer than 10 digits, because that is not a complete number to compare with.
     */
    public static function normalizedPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        return strlen($digits) >= 10 ? substr($digits, -10) : null;
    }

    /**
     * An email in the form used to compare two of them: trimmed and lowercase.
     */
    public static function normalizedEmail(?string $email): string
    {
        return strtolower(trim((string) $email));
    }

    /**
     * An RFC normalized: trimmed, uppercase, and spaces removed.
     */
    public static function normalizeRfc(?string $rfc): ?string
    {
        if ($rfc === null) {
            return null;
        }

        return strtoupper(str_replace(' ', '', trim($rfc)));
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * First and last name together, e.g. "Ana Sofía Ramírez Cruz".
     *
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name.' '.$this->last_name));
    }

    /**
     * Find guests by name, email, phone or document number.
     *
     * Every word of the term must match at least one of those fields, so "ramirez ana"
     * finds "Ana Sofía Ramírez" and a full name can be typed in any order.
     *
     * @param  Builder<Guest>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $words = preg_split('/\s+/', trim((string) $term), -1, PREG_SPLIT_NO_EMPTY);

        foreach ($words as $word) {
            $like = '%'.$word.'%';

            $query->where(function (Builder $query) use ($like): void {
                $query->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('document_number', 'like', $like);
            });
        }
    }
}
