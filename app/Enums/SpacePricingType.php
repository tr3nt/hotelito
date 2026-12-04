<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How a space (hall, garden, restaurant) is charged for an event.
 */
enum SpacePricingType: string
{
    case PerEvent = 'per_event';
    case PerHour = 'per_hour';
    case PerDay = 'per_day';

    /**
     * Human-readable name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.space_pricing_type.'.$this->value);
    }

    /**
     * What the base price is per, to show next to the amount (es-MX): "por evento", "por hora", "por día".
     */
    public function unit(): string
    {
        return __('enums.space_pricing_unit.'.$this->value);
    }

    /**
     * Options for select inputs in the frontend.
     *
     * @return list<array{value: string, label: string, unit: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $type): array => ['value' => $type->value, 'label' => $type->label(), 'unit' => $type->unit()],
            self::cases(),
        );
    }
}
