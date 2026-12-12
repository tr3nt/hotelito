<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a booking (a room reservation or an event) was made. It is not the commercial channel of a reservation
 * (`ReservationSource`: direct, WhatsApp, Booking.com…); it tells whether the booking came in from outside the panel.
 */
enum BookingSource: string
{
    case Panel = 'panel';
    case PublicApi = 'public_api';
    case Telegram = 'telegram';

    /**
     * Human-readable name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.booking_source.'.$this->value);
    }

    /**
     * The name to use inside a sentence («Nueva reservación desde el sitio web»).
     */
    public function inlineLabel(): string
    {
        return __('enums.booking_source_inline.'.$this->value);
    }

    /**
     * The origins that arrive on their own, without anyone at the panel creating them: the ones that raise a notice.
     *
     * @return list<self>
     */
    public static function external(): array
    {
        return [self::PublicApi, self::Telegram];
    }

    /**
     * @return list<string>
     */
    public static function externalValues(): array
    {
        return array_map(fn (self $source): string => $source->value, self::external());
    }
}
