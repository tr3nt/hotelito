<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Not scoped by BelongsToHotel: the authentication guard resolves this model itself.
 * `hotel_id`, `role`, `is_active` and `is_superadmin` are intentionally not fillable.
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Default attribute values, mirroring the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'is_superadmin' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'is_superadmin' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function belongsToHotel(int $hotelId): bool
    {
        return $this->hotel_id !== null && (int) $this->hotel_id === $hotelId;
    }

    /**
     * Platform staff who administer the client hotels. They have no hotel and no role inside one.
     */
    public function isSuperadmin(): bool
    {
        return $this->is_superadmin === true;
    }

    /**
     * Deactivated employees keep their record (and the payments they recorded) but cannot use the system.
     */
    public function isActive(): bool
    {
        return $this->is_active === true;
    }

    /**
     * Name of the route where the user lands after signing in (and when opening `/app`).
     * Housekeeping staff only have the cleaning board, accounting only has invoices; superadmins have the platform panel.
     */
    public function homeRoute(): string
    {
        if ($this->isSuperadmin()) {
            return 'admin.dashboard';
        }

        return match (true) {
            $this->role?->can(Permission::AccessFrontDesk) === true => 'app.dashboard',
            // Accounting only works with invoices.
            $this->role === UserRole::Accountant => 'app.invoices.index',
            default => 'app.housekeeping.index',
        };
    }

    /**
     * Whether the user is attached to a hotel that is currently active.
     */
    public function hasActiveHotel(): bool
    {
        return $this->hotel_id !== null && $this->hotel?->is_active === true;
    }

    /**
     * Send the password reset link in Spanish.
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }
}
