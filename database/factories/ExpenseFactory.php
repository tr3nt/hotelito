<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Models\Expense;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    /**
     * The user is created for the same hotel as the expense, so a factory never mixes tenants.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'user_id' => fn (array $attributes) => User::factory()->state(['hotel_id' => $attributes['hotel_id']]),
            'category' => ExpenseCategory::Utilities,
            'method' => PaymentMethod::Transfer,
            'description' => 'Recibo de luz CFE',
            'amount' => fake()->randomElement([850, 1200, 2400]),
            'expense_date' => now()->toDateString(),
            'reference' => null,
            'notes' => null,
        ];
    }

    public function ofCategory(ExpenseCategory $category): static
    {
        return $this->state(fn (array $attributes) => [
            'category' => $category,
        ]);
    }

    public function via(PaymentMethod $method): static
    {
        return $this->state(fn (array $attributes) => [
            'method' => $method,
        ]);
    }

    public function on(string $date): static
    {
        return $this->state(fn (array $attributes) => [
            'expense_date' => $date,
        ]);
    }
}
