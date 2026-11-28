<?php

declare(strict_types=1);

namespace App\Enums;

enum AiConversationStatus: string
{
    case Active = 'active';
    case HandedOff = 'handed_off';
    case Closed = 'closed';

    /**
     * Human-readable status name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.ai_conversation_status.'.$this->value);
    }

    /**
     * Vuetify theme color used to render the status.
     */
    public function color(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::HandedOff => 'warning',
            self::Closed => 'grey',
        };
    }

    /**
     * Only active conversations accept new messages for the AI receptionist.
     */
    public function acceptsMessages(): bool
    {
        return $this === self::Active;
    }
}
