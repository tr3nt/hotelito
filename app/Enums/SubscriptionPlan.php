<?php

declare(strict_types=1);

namespace App\Enums;

enum SubscriptionPlan: string
{
    case Posada = 'posada';
    case Boutique = 'boutique';

    /**
     * Human-readable plan name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.subscription_plan.'.$this->value);
    }

    /**
     * Monthly price in MXN.
     */
    public function monthlyPrice(): int
    {
        return match ($this) {
            self::Posada => 499,
            self::Boutique => 899,
        };
    }

    /**
     * Number of rooms the plan is meant for. It is a suggestion, not a hard limit.
     */
    public function roomLimit(): int
    {
        return match ($this) {
            self::Posada => 10,
            self::Boutique => 30,
        };
    }

    /**
     * Vuetify theme color used to render the plan.
     */
    public function color(): string
    {
        return match ($this) {
            self::Posada => 'secondary',
            self::Boutique => 'primary',
        };
    }

    /**
     * Options for select inputs and chips in the frontend.
     *
     * @return list<array{value: string, label: string, price: int, room_limit: int, color: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $plan): array => [
                'value' => $plan->value,
                'label' => $plan->label(),
                'price' => $plan->monthlyPrice(),
                'room_limit' => $plan->roomLimit(),
                'color' => $plan->color(),
            ],
            self::cases(),
        );
    }
}
