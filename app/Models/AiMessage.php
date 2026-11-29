<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiMessageRole;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\AiMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message of an AI conversation, in the OpenAI-compatible format. `hotel_id` is not fillable.
 */
#[Fillable(['role', 'content', 'tool_calls', 'tool_call_id', 'tool_name', 'external_message_id'])]
class AiMessage extends Model
{
    /** @use HasFactory<AiMessageFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => AiMessageRole::class,
            'tool_calls' => 'array',
        ];
    }

    /**
     * @return BelongsTo<AiConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }
}
