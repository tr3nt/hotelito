<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SupplyCategory;
use App\Enums\SupplyStatus;
use App\Models\Hotel;
use App\Models\Supply;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supply>
 */
class SupplyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'name' => fake()->unique()->words(2, true),
            'category' => SupplyCategory::Bathroom,
            'status' => SupplyStatus::Sufficient,
            'sale_price' => null,
            'notes' => null,
            'purchase_quantity' => null,
            'is_active' => true,
        ];
    }

    /**
     * A minibar product sold at the given price in MXN.
     */
    public function minibar(float $price = 40): static
    {
        return $this->state(fn (array $attributes) => [
            'category' => SupplyCategory::Minibar,
            'sale_price' => $price,
        ]);
    }

    public function withStatus(SupplyStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function withPurchaseQuantity(string $quantity): static
    {
        return $this->state(fn (array $attributes) => [
            'purchase_quantity' => $quantity,
        ]);
    }
}
