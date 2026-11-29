<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Http\Resources\AiConversationResource;
use App\Models\AiConversation;
use Illuminate\Http\Request;

/**
 * What the dashboard needs to show the AI assistant: whether it can answer and the conversation in progress.
 * Conversations resolve through the hotel scope of the signed-in user.
 */
class AiAssistantPanel
{
    /**
     * The latest messages shown in the dashboard; the full history is on the assistant's page.
     */
    private const MESSAGES_LIMIT = 100;

    public function __construct(private OpenRouterClient $client) {}

    /**
     * @return array{is_configured: bool, active_conversation: array<string, mixed>|null}
     */
    public function forDashboard(Request $request): array
    {
        $conversation = AiConversation::query()->activeAssistant()->first();

        return [
            'is_configured' => $this->client->isConfigured(),
            'active_conversation' => $conversation === null ? null : [
                ...(new AiConversationResource($conversation))->resolve($request),
                'timeline' => AiTimeline::build(
                    $conversation->messages()->orderByDesc('id')->limit(self::MESSAGES_LIMIT)->get()->reverse()->values(),
                ),
            ],
        ];
    }
}
