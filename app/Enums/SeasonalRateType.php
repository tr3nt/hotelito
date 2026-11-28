<?php

declare(strict_types=1);

namespace App\Enums;

enum SeasonalRateType: string
{
    case Percentage = 'percentage';
    case FixedPrice = 'fixed_price';

    /**
     * Human-readable type name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.seasonal_rate_type.'.$this->value);
    }

    /**
     * Options for select inputs in the frontend.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
            ],
            self::cases(),
        );
    }
}
