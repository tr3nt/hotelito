<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'hotel_id' => Hotel::factory(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::Owner,
            'is_active' => true,
            'is_superadmin' => false,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * An employee whose access was deactivated.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function role(UserRole $role): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => $role,
        ]);
    }

    /**
     * A platform superadmin: no hotel and no role inside a hotel.
     */
    public function superadmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'hotel_id' => null,
            'role' => null,
            'is_superadmin' => true,
        ]);
    }

    /**
     * A user without hotel, as a future platform superadmin would be.
     */
    public function withoutHotel(): static
    {
        return $this->state(fn (array $attributes) => [
            'hotel_id' => null,
        ]);
    }
}
