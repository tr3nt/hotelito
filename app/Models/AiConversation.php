<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiConversationChannel;
use App\Enums\AiConversationStatus;
use App\Enums\AiMessageRole;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\AiConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A chat between a guest (or a tester) and the AI receptionist. `hotel_id` is not fillable.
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
