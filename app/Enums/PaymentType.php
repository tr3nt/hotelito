<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentType: string
{
    case Payment = 'payment';
    case Refund = 'refund';

    /**
     * Human-readable type name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.payment_type.'.$this->value);
    }

    /**
     * Vuetify theme color used to render the type.
     */
    public function color(): string
    {
        return match ($this) {
            self::Payment => 'success',
            self::Refund => 'error',
        };
    }

    /**
     * Options for select inputs and chips in the frontend.
     *
     * @return list<array{value: string, label: string, color: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
                'color' => $type->color(),
            ],
            self::cases(),
        );
    }
}
