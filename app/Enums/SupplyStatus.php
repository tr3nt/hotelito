<?php

declare(strict_types=1);

namespace App\Enums;

enum SupplyStatus: string
{
    case Sufficient = 'sufficient';
    case Low = 'low';
    case OutOfStock = 'out_of_stock';

    /**
     * Human-readable status name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.supply_status.'.$this->value);
    }

    /**
     * Vuetify theme color used to render the status, like a traffic light.
     */
    public function color(): string
    {
        return match ($this) {
            self::Sufficient => 'success',
            self::Low => 'warning',
            self::OutOfStock => 'error',
        };
    }

    /**
     * Material Design Icons name used to render the status.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Sufficient => 'mdi-check-circle-outline',
            self::Low => 'mdi-alert-outline',
            self::OutOfStock => 'mdi-close-circle-outline',
        };
    }

    /**
     * Whether the hotel has to buy more: running low or already out.
     */
    public function needsRestock(): bool
    {
        return $this !== self::Sufficient;
    }

    /**
     * Statuses that need restocking.
     *
     * @return list<self>
     */
    public static function restockStatuses(): array
    {
        return [self::Low, self::OutOfStock];
    }

    /**
     * Options for select inputs and buttons in the frontend.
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
