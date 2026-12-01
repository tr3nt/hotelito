<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiConversationChannel;
use App\Enums\AiConversationStatus;
use App\Enums\AiMessageRole;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\AiConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A chat with the hotel's AI: the team's internal assistant (`simulator` channel) or a guest on WhatsApp.
 * `hotel_id` is not fillable.
 */
#[Fillable(['channel', 'external_id', 'guest_name', 'guest_phone', 'status', 'last_message_at'])]
class AiConversation extends Model
{
    /** @use HasFactory<AiConversationFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * Default attribute values, mirroring the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'channel' => 'simulator',
        'status' => 'active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => AiConversationChannel::class,
            'status' => AiConversationStatus::class,
            'last_message_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<AiMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class);
    }

    /**
     * The prefix of `external_id` of a Telegram chat with a member of the team.
     */
    public const TELEGRAM_STAFF_PREFIX = 'staff:';

    /**
     * The prefix of `external_id` of a Telegram chat with a guest.
     */
    public const TELEGRAM_GUEST_PREFIX = 'guest:';

    /**
     * Whether the AI talks to the hotel's team (the internal assistant) instead of a guest.
     *
     * The panel is always the team. WhatsApp is always a guest. A Telegram chat is one or the other: the job that
     * receives it sets `external_id` from who the chat belongs to (a linked, active user or not), never from the message.
     */
    public function isInternal(): bool
    {
        return match ($this->channel) {
            AiConversationChannel::Simulator => true,
            AiConversationChannel::Whatsapp => false,
            AiConversationChannel::Telegram => str_starts_with((string) $this->external_id, self::TELEGRAM_STAFF_PREFIX),
        };
    }

    /**
     * The internal assistant's conversations that still accept messages, the most recent first.
     * WhatsApp chats are real guests' and are never part of the assistant.
     *
     * @param  Builder<AiConversation>  $query
     */
    public function scopeActiveAssistant(Builder $query): void
    {
        $query->where('channel', AiConversationChannel::Simulator)
            ->where('status', AiConversationStatus::Active)
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');
    }

    /**
     * Store a message of this conversation. The hotel is set from the conversation, not from the
     * session, so it also works when there is no signed-in user (for example a channel webhook).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function addMessage(AiMessageRole $role, array $attributes = []): AiMessage
    {
        $message = new AiMessage([...$attributes, 'role' => $role]);
        $message->hotel_id = $this->hotel_id;

        $this->messages()->save($message);
        $this->forceFill(['last_message_at' => now()])->save();

        return $message;
    }
}
