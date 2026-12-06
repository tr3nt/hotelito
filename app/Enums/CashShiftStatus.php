<?php

declare(strict_types=1);

namespace App\Enums;

enum CashShiftStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    /**
     * Human-readable status name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.cash_shift_status.'.$this->value);
    }

    /**
     * Vuetify theme color used to render the status.
     */
    public function color(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Closed => 'success',
        };
    }

    /**
     * Material Design Icons name used to render the status.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Open => 'mdi-lock-open-outline',
            self::Closed => 'mdi-lock-outline',
        };
    }

    /**
     * Options for select inputs and status menus in the frontend.
     *
     * @return list<array{value: string, label: string, color: string, icon: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
                'color' => $status->color(),
                'icon' => $status->icon(),
            ],
            self::cases(),
        );
    }
}
