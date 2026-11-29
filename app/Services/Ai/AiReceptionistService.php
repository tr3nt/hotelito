<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiMessageRole;
use App\Exceptions\OpenRouterException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * The AI receptionist: sends the conversation to the model, runs the tools it asks for against the
 * hotel's real data and stores every step of the exchange.
 */
class AiReceptionistService
{
    /**
     * Model calls per guest message. The last one is sent without tools so it must answer in text.
     */
    public const MAX_ROUNDS = 4;

    private const HISTORY_LIMIT = 40;

    public function __construct(
        private OpenRouterClient $client,
        private AiTools $tools,
        private AiSystemPrompt $systemPrompt,
    ) {}

    /**
     * Answer a guest message and return the assistant's final reply.
     *
     * `$externalMessageId` is the id the channel gave the guest's message (a WhatsApp "wamid"), stored with it.
     *
     * @throws OpenRouterException When the AI provider is not configured or cannot answer. Nothing is stored in that case.
     * @throws ValidationException When the conversation is already being answered.
     */
    public function reply(AiConversation $conversation, string $text, ?string $externalMessageId = null): AiMessage
    {
        if (! $this->client->isConfigured()) {
            throw OpenRouterException::notConfigured();
        }

        // One answer at a time per conversation, so two quick messages never run the tools twice.
        $lock = Cache::lock('ai-conversation:'.$conversation->id, 150);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['message' => __('ai.still_replying')]);
        }

        try {
            return $this->run($conversation, $text, $externalMessageId);
        } finally {
            $lock->release();
        }
    }

    private function run(AiConversation $conversation, string $text, ?string $externalMessageId): AiMessage
    {
        $userMessage = $conversation->addMessage(AiMessageRole::User, [
            'content' => $text,
            'external_message_id' => $externalMessageId,
        ]);
        $systemMessage = ['role' => 'system', 'content' => $this->systemPrompt->build($conversation->hotel)];
        $toolDefinitions = $this->tools->definitions();
        $stepsAfterUser = 0;

        try {
            for ($round = 1; $round <= self::MAX_ROUNDS; $round++) {
                $isLastRound = $round === self::MAX_ROUNDS;

                $reply = $this->client->chat(
                    [$systemMessage, ...$this->history($conversation)],
                    $isLastRound ? [] : $toolDefinitions,
                );

                if ($reply['tool_calls'] === [] || $isLastRound) {
                    return $conversation->addMessage(AiMessageRole::Assistant, [
                        'content' => filled($reply['content']) ? $reply['content'] : __('ai.fallback_reply'),
                    ]);
                }

                $conversation->addMessage(AiMessageRole::Assistant, [
                    'content' => $reply['content'],
                    'tool_calls' => $reply['tool_calls'],
                ]);
                $stepsAfterUser++;

                foreach ($reply['tool_calls'] as $toolCall) {
                    $result = $this->tools->execute(
                        $conversation,
                        $toolCall['function']['name'],
                        $toolCall['function']['arguments'],
                    );

                    $conversation->addMessage(AiMessageRole::Tool, [
                        'content' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'tool_call_id' => $toolCall['id'],
                        'tool_name' => $toolCall['function']['name'],
                    ]);
                    $stepsAfterUser++;
                }
            }
        } catch (OpenRouterException $exception) {
            // Nothing happened yet: drop the guest message so they can simply send it again.
            if ($stepsAfterUser === 0) {
                $userMessage->delete();
            }

            throw $exception;
        }

        // Unreachable: the last round always returns above.
        throw OpenRouterException::invalidResponse();
    }

    /**
     * The latest messages in the OpenAI-compatible format, starting at a guest message so a tool result
     * never appears without the call that produced it.
     *
     * @return list<array<string, mixed>>
     */
    private function history(AiConversation $conversation): array
    {
        $messages = $conversation->messages()
            ->orderByDesc('id')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->reverse()
            ->values();

        while ($messages->isNotEmpty() && $messages->first()->role !== AiMessageRole::User) {
            $messages->shift();
        }

        return $messages->map(fn (AiMessage $message): array => match ($message->role) {
            AiMessageRole::User => ['role' => 'user', 'content' => $message->content],
            AiMessageRole::Assistant => array_filter([
                'role' => 'assistant',
                'content' => $message->content,
                'tool_calls' => $message->tool_calls,
            ], fn (mixed $value, string $key): bool => $key === 'role' || $key === 'content' || $value !== null, ARRAY_FILTER_USE_BOTH),
            AiMessageRole::Tool => [
                'role' => 'tool',
                'tool_call_id' => $message->tool_call_id,
                'name' => $message->tool_name,
                'content' => $message->content,
            ],
        })->all();
    }
}
