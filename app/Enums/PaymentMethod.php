<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Card = 'card';
    case Transfer = 'transfer';
    case Other = 'other';

    /**
     * Human-readable method name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.payment_method.'.$this->value);
    }

    /**
     * Material Design Icons name used to render the method.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Cash => 'mdi-cash',
            self::Card => 'mdi-credit-card-outline',
            self::Transfer => 'mdi-bank-transfer',
            self::Other => 'mdi-dots-horizontal-circle-outline',
        };
    }

    /**
     * Vuetify theme color used to render the method.
     */
    public function color(): string
    {
        return match ($this) {
            self::Cash => 'success',
            self::Card => 'info',
            self::Transfer => 'secondary',
            self::Other => 'grey',
        };
    }

    /**
     * Options for select inputs and chips in the frontend.
     *
     * @return list<array{value: string, label: string, icon: string, color: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $method): array => [
                'value' => $method->value,
                'label' => $method->label(),
                'icon' => $method->icon(),
                'color' => $method->color(),
            ],
            self::cases(),
        );
    }
}
