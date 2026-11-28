<?php

declare(strict_types=1);

namespace App\Enums;

enum AiConversationChannel: string
{
    case Simulator = 'simulator';
    case Whatsapp = 'whatsapp';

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
        };
    }
}
