<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiMessageRole;
use App\Exceptions\OpenRouterException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The hotel's AI: sends the conversation to the model, runs the tools it asks for against the
 * hotel's real data and stores every step of the exchange. It is the internal assistant for the team
 * in the panel and the receptionist for guests on WhatsApp, depending on the channel of the conversation.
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
        private AiGuidedTours $tours,
    ) {}

    /**
     * Answer a message and return the assistant's final reply.
     *
     * `$externalMessageId` is the id the channel gave the message (a WhatsApp "wamid"), stored with it.
     * `$user` is the team member writing in the panel, so the internal assistant knows who it is helping and
     * its tools can check that person's permissions. It is null for channels without a signed-in person (WhatsApp).
     * `$canNavigate` is false on screens that cannot follow a `navigate` client action.
     *
     * @throws OpenRouterException When the AI provider is not configured or cannot answer. Nothing is stored in that case.
     * @throws ValidationException When the conversation is already being answered.
     * @throws InvalidArgumentException When the conversation is the team's and there is no user of its hotel.
     */
    public function reply(AiConversation $conversation, string $text, ?string $externalMessageId = null, ?User $user = null, bool $canNavigate = true): AiReply
    {
        // The internal assistant exposes the hotel's data: it only runs for a member of that same hotel.
        if ($conversation->isInternal() && ($user === null || (int) $user->hotel_id !== (int) $conversation->hotel_id)) {
            throw new InvalidArgumentException('The internal assistant needs a user of the hotel of the conversation.');
        }

        if (! $this->client->isConfigured()) {
            throw OpenRouterException::notConfigured();
        }

        // One answer at a time per conversation, so two quick messages never run the tools twice.
        $lock = Cache::lock('ai-conversation:'.$conversation->id, 150);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['message' => __('ai.still_replying')]);
        }

        try {
            return $this->run($conversation, $text, $externalMessageId, new AiToolContext($user, $canNavigate));
        } finally {
            $lock->release();
        }
    }

    private function run(AiConversation $conversation, string $text, ?string $externalMessageId, AiToolContext $context): AiReply
    {
        $userMessage = $conversation->addMessage(AiMessageRole::User, [
            'content' => $text,
            'external_message_id' => $externalMessageId,
        ]);
        $systemMessage = ['role' => 'system', 'content' => $this->systemPrompt->build($conversation, $context->user)];
        $toolDefinitions = $this->tools->definitions($conversation);
        $stepsAfterUser = 0;

        try {
            for ($round = 1; $round <= self::MAX_ROUNDS; $round++) {
                $isLastRound = $round === self::MAX_ROUNDS;

                $reply = $this->client->chat(
                    [$systemMessage, ...$this->history($conversation)],
                    $isLastRound ? [] : $toolDefinitions,
                );

                if ($reply['tool_calls'] === [] || $isLastRound) {
                    $message = $conversation->addMessage(AiMessageRole::Assistant, [
                        'content' => filled($reply['content']) ? $reply['content'] : $this->fallbackReply($conversation),
                    ]);

                    $this->startTourTheModelSkipped($conversation, $text, $context);

                    return new AiReply($message, $context->clientActions);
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
                        $context,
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
     * The team asked how to do one of the tasks that have a guided tour, and the model only wrote the steps: start the
     * tour anyway, so the answer is always followed by the pointers on screen. It is recorded like any other tool use
     * (so the chat shows its chip) and follows the same permission rules; a role without access just gets the text.
     */
    private function startTourTheModelSkipped(AiConversation $conversation, string $text, AiToolContext $context): void
    {
        $alreadyStarted = collect($context->clientActions)->contains(fn (array $action): bool => $action['type'] === 'start_tour');
        $tour = $conversation->isInternal() && ! $alreadyStarted ? $this->tours->forMessage($text) : null;

        if ($tour === null) {
            return;
        }

        $arguments = json_encode(['tour_id' => $tour]);
        $result = $this->tools->execute($conversation, AiTools::START_GUIDED_TOUR, $arguments, $context);

        if (($result['ok'] ?? false) !== true) {
            return;
        }

        $callId = 'auto_tour_'.$conversation->id.'_'.now()->timestamp;
        $conversation->addMessage(AiMessageRole::Assistant, [
            'content' => null,
            'tool_calls' => [['id' => $callId, 'type' => 'function', 'function' => ['name' => AiTools::START_GUIDED_TOUR, 'arguments' => $arguments]]],
        ]);
        $conversation->addMessage(AiMessageRole::Tool, [
            'content' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'tool_call_id' => $callId,
            'tool_name' => AiTools::START_GUIDED_TOUR,
        ]);
    }

    private function fallbackReply(AiConversation $conversation): string
    {
        return __($conversation->isInternal() ? 'ai.fallback_reply_internal' : 'ai.fallback_reply');
    }

    /**
     * The latest messages in the OpenAI-compatible format, starting at a user message so a tool result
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
