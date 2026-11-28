<?php

declare(strict_types=1);

namespace App\Enums;

enum StaffPaymentType: string
{
    case Salary = 'salary';
    case Tip = 'tip';
    case Bonus = 'bonus';
    case Advance = 'advance';

    /**
     * Human-readable type name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.staff_payment_type.'.$this->value);
    }

    /**
     * Vuetify theme color used to render the type.
     */
    public function color(): string
    {
        return match ($this) {
            self::Salary => 'primary',
            self::Tip => 'success',
            self::Bonus => 'info',
            self::Advance => 'warning',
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
