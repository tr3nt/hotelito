<?php

declare(strict_types=1);

namespace App\Enums;

enum AiConversationChannel: string
{
    case Simulator = 'simulator';
    case Whatsapp = 'whatsapp';
    case Telegram = 'telegram';

    /**
     * Human-readable channel name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.ai_conversation_channel.'.$this->value);
    }

    /**
     * The reservation source for bookings made through this channel.
     */
    public function reservationSource(): ReservationSource
    {
        return match ($this) {
            self::Simulator => ReservationSource::Direct,
            self::Whatsapp => ReservationSource::Whatsapp,
            // There is no Telegram source in the reservation sources, so these bookings are filed as "other".
            self::Telegram => ReservationSource::Other,
        };
    }

    /**
     * Where the bookings made through this channel say they came from. Only Telegram counts as outside the panel for
     * now: the assistant of the portal is the team's own work, and WhatsApp bookings are already told apart by their
     * reservation source (`ReservationSource::Whatsapp`).
     */
    public function bookingSource(): BookingSource
    {
        return match ($this) {
            self::Telegram => BookingSource::Telegram,
            self::Simulator, self::Whatsapp => BookingSource::Panel,
        };
    }
}
