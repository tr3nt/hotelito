<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AiConversationChannel;
use App\Enums\AiConversationStatus;
use App\Models\AiConversation;
use App\Models\Hotel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiConversation>
 */
class AiConversationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'channel' => AiConversationChannel::Simulator,
            'external_id' => null,
            'guest_name' => 'Huésped de prueba',
            'guest_phone' => null,
            'status' => AiConversationStatus::Active,
            'last_message_at' => now(),
        ];
    }

    public function withStatus(AiConversationStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
        ]);
    }
}
