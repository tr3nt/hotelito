<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\AiConversationChannel;
use App\Enums\AiConversationStatus;
use App\Models\AiConversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AiConversation
 */
class AiConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'channel' => $this->channel->value,
            'channel_label' => $this->channel->label(),
            'is_test' => $this->channel === AiConversationChannel::Simulator,
            'guest_name' => $this->guest_name,
            'guest_phone' => $this->guest_phone,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'accepts_messages' => $this->status->acceptsMessages(),
            'is_whatsapp' => $this->channel === AiConversationChannel::Whatsapp,
            'is_telegram' => $this->channel === AiConversationChannel::Telegram,
            // Whether the AI is talking to the team (the panel's assistant or a staff chat on Telegram) and not to a guest.
            'is_internal' => $this->isInternal(),
            // Only the simulator is written from the panel: a WhatsApp conversation is a real guest's chat.
            'panel_can_send' => $this->channel === AiConversationChannel::Simulator && $this->status->acceptsMessages(),
            'can_resume' => $this->status === AiConversationStatus::HandedOff,
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
