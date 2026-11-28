<?php

declare(strict_types=1);

namespace App\Enums;

enum ReservationSource: string
{
    case Direct = 'direct';
    case Whatsapp = 'whatsapp';
    case Phone = 'phone';
    case Booking = 'booking';
    case Airbnb = 'airbnb';
    case Other = 'other';

    /**
     * Human-readable channel name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.reservation_source.'.$this->value);
    }

    /**
     * Options for select inputs in the frontend.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $source): array => [
                'value' => $source->value,
                'label' => $source->label(),
            ],
            self::cases(),
        );
    }
}
