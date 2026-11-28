<?php

declare(strict_types=1);

namespace App\Enums;

enum PayFrequency: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Biweekly = 'biweekly';
    case Monthly = 'monthly';

    /**
     * Human-readable frequency for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.pay_frequency.'.$this->value);
    }

    /**
     * Options for select inputs in the frontend.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $frequency): array => [
                'value' => $frequency->value,
                'label' => $frequency->label(),
            ],
            self::cases(),
        );
    }
}
