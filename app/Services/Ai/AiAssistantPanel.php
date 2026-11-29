<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Http\Resources\AiConversationResource;
use App\Models\AiConversation;
use Illuminate\Http\Request;

/**
 * What the floating AI assistant needs: whether it can answer and the conversation in progress.
 * Conversations resolve through the hotel scope of the signed-in user.
 */
class AiAssistantPanel
{
    /**
     * The latest messages shown in the widget; the full history is on the assistant's page.
     */
    private const MESSAGES_LIMIT = 100;

    public function __construct(private OpenRouterClient $client) {}

    /**
     * The state of the widget: its connection and the latest active conversation of the hotel, if any.
     *
     * @return array{is_configured: bool, conversation: array<string, mixed>|null, error: string|null}
     */
    public function state(Request $request, ?AiConversation $conversation = null, ?string $error = null): array
    {
        $conversation ??= AiConversation::query()->activeAssistant()->first();

        return [
            'is_configured' => $this->client->isConfigured(),
            'conversation' => $conversation === null ? null : $this->present($conversation, $request),
            'error' => $error,
        ];
    }

    /**
     * A conversation with its messages formatted for the chat: bubbles and chips, never raw tool data.
     *
     * @return array<string, mixed>
     */
    public function present(AiConversation $conversation, Request $request): array
    {
        return [
            ...(new AiConversationResource($conversation))->resolve($request),
            'timeline' => AiTimeline::build(
                $conversation->messages()->orderByDesc('id')->limit(self::MESSAGES_LIMIT)->get()->reverse()->values(),
            ),
        ];
    }
}
