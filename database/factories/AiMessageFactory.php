<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AiMessageRole;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Hotel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiMessage>
 */
class AiMessageFactory extends Factory
{
    /**
     * The conversation is created for the same hotel as the message, so a factory never mixes tenants.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'ai_conversation_id' => fn (array $attributes) => AiConversation::factory()->state(['hotel_id' => $attributes['hotel_id']]),
            'role' => AiMessageRole::User,
            'content' => fake()->sentence(),
            'tool_calls' => null,
            'tool_call_id' => null,
            'tool_name' => null,
        ];
    }
}
