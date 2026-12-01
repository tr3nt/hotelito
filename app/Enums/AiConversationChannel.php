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
}
