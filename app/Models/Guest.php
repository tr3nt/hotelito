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
        ];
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
