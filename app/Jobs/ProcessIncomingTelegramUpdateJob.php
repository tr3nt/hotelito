<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiConversationChannel;
use App\Enums\AiConversationStatus;
use App\Enums\AiMessageRole;
use App\Enums\Permission;
use App\Exceptions\OpenRouterException;
use App\Exceptions\TelegramException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Hotel;
use App\Models\User;
use App\Services\Ai\AiReceptionistService;
use App\Services\Telegram\TelegramBotClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Handles one message that someone sent to a hotel's Telegram bot.
 *
 * It decides who is writing: an active member of that hotel whose `telegram_chat_id` matches gets the internal assistant
 * (with the tools of their role); anyone else is a guest and gets the receptionist, which only sees availability and
 * reservations. It runs outside any session, so every query filters by the hotel explicitly.
 * Telegram and the queue retry, so it is idempotent: the same update is never answered twice.
 */
class ProcessIncomingTelegramUpdateJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * Seconds to wait before each retry.
     *
     * @var list<int>
     */
    public array $backoff = [10, 30, 60];

    /**
     * Enough for four model rounds plus the delivery.
     */
    public int $timeout = 180;

    /**
     * Same limit as the panel's chat.
     */
    private const MAX_TEXT_LENGTH = 1000;

    public function __construct(
        public readonly int $hotelId,
        public readonly string $chatId,
        public readonly string $updateId,
        public readonly ?string $text,
        public readonly ?string $contactName,
    ) {}

    public function handle(AiReceptionistService $receptionist, TelegramBotClient $telegram): void
    {
        $hotel = $this->hotel();

        // The hotel may have switched Telegram off between the webhook and now.
        if ($hotel === null) {
            return;
        }

        // One message at a time per chat: two quick messages never open two conversations or run the AI twice.
        $lock = Cache::lock("telegram:{$hotel->id}:{$this->chatId}", 240);
        $lock->block(30);

        try {
            $this->process($hotel, $receptionist, $telegram);
        } catch (TelegramException $exception) {
            // Telegram being down or rate limiting is worth retrying; a rejected request fails the same way every time.
            if ($exception->isRetryable()) {
                throw $exception;
            }

            report($exception);
            $this->fail($exception);
        } finally {
            $lock->release();
        }
    }

    /**
     * After the last attempt, tell the person something went wrong instead of leaving them without an answer.
     */
    public function failed(Throwable $exception): void
    {
        if (! $exception instanceof OpenRouterException) {
            return;
        }

        try {
            $hotel = $this->hotel();

            if ($hotel !== null) {
                app(TelegramBotClient::class)->sendMessage((string) $hotel->telegram_bot_token, $this->chatId, __('ai.fallback_reply_internal'));
            }
        } catch (Throwable $sendFailure) {
            report($sendFailure);
        }
    }

    private function hotel(): ?Hotel
    {
        $hotel = Hotel::query()
            ->whereKey($this->hotelId)
            ->where('is_active', true)
            ->where('telegram_enabled', true)
            ->first();

        return filled($hotel?->telegram_bot_token) ? $hotel : null;
    }

    private function process(Hotel $hotel, AiReceptionistService $receptionist, TelegramBotClient $telegram): void
    {
        $incoming = AiMessage::query()
            ->where('hotel_id', $hotel->id)
            ->where('role', AiMessageRole::User)
            ->where('external_message_id', $this->incomingId())
            ->first();

        // A repeated update is never processed again. The only thing that can still be pending is a
        // reply that was stored but could not be delivered on a previous attempt.
        if ($incoming !== null) {
            $this->deliverPendingReply($hotel, $incoming, $telegram);

            return;
        }

        $text = trim((string) $this->text);

        if ($text === '') {
            $this->send($hotel, $telegram, __('telegram.unsupported_reply'));

            return;
        }

        if ($this->isIdCommand($text)) {
            $this->send($hotel, $telegram, __('telegram.my_id', ['chat_id' => $this->chatId]));

            return;
        }

        $user = $this->linkedUser($hotel);

        // Housekeeping has no access to guests, rooms or reports, so the assistant is not theirs to use.
        if ($user !== null && ! $user->can(Permission::AccessFrontDesk->value)) {
            $this->send($hotel, $telegram, __('telegram.no_access'));

            return;
        }

        $conversation = $this->conversation($hotel, $user);

        $reply = $receptionist->reply(
            $conversation,
            mb_substr($text, 0, self::MAX_TEXT_LENGTH),
            $this->incomingId(),
            $user,
            canNavigate: false,
        )->message;

        $this->deliver($hotel, $reply, $telegram);
    }

    private function incomingId(): string
    {
        return "tg:{$this->updateId}";
    }

    /**
     * `/mi-id` (and `/start`, what Telegram sends when someone opens the bot), with or without the `@botname` suffix.
     */
    private function isIdCommand(string $text): bool
    {
        $command = mb_strtolower(explode('@', (string) preg_split('/\s+/', $text)[0])[0]);

        return in_array($command, ['/mi-id', '/start'], true);
    }

    /**
     * The active member of this hotel linked to the chat. A chat id linked in another hotel never matches.
     */
    private function linkedUser(Hotel $hotel): ?User
    {
        return User::query()
            ->where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->where('telegram_chat_id', $this->chatId)
            ->first();
    }

    /**
     * The open conversation of this chat with the hotel, or a new one. Staff and guests never share one:
     * the prefix of `external_id` is what tells the AI which of the two it is talking to.
     */
    private function conversation(Hotel $hotel, ?User $user): AiConversation
    {
        $externalId = ($user === null ? AiConversation::TELEGRAM_GUEST_PREFIX : AiConversation::TELEGRAM_STAFF_PREFIX).$this->chatId;
        $name = $user?->name ?? $this->contactName;

        $conversation = AiConversation::query()
            ->where('hotel_id', $hotel->id)
            ->where('channel', AiConversationChannel::Telegram)
            ->where('external_id', $externalId)
            ->where('status', AiConversationStatus::Active)
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->first();

        if ($conversation === null) {
            $conversation = new AiConversation([
                'channel' => AiConversationChannel::Telegram,
                'external_id' => $externalId,
                'guest_name' => $name,
                'status' => AiConversationStatus::Active,
                'last_message_at' => now(),
            ]);
            $conversation->hotel_id = $hotel->id;
            $conversation->save();
        } elseif (blank($conversation->guest_name) && filled($name)) {
            $conversation->update(['guest_name' => $name]);
        }

        return $conversation;
    }

    /**
     * Send a message that is not part of the stored conversation.
     */
    private function send(Hotel $hotel, TelegramBotClient $telegram, string $text): void
    {
        $telegram->sendMessage((string) $hotel->telegram_bot_token, $this->chatId, $text);
    }

    /**
     * Send a stored reply and mark it as delivered.
     */
    private function deliver(Hotel $hotel, AiMessage $reply, TelegramBotClient $telegram): void
    {
        $this->send($hotel, $telegram, (string) $reply->content);

        $reply->external_message_id = $this->incomingId().':reply';
        $reply->save();
    }

    /**
     * Send the answer to an already stored message when it was never delivered.
     */
    private function deliverPendingReply(Hotel $hotel, AiMessage $incoming, TelegramBotClient $telegram): void
    {
        $reply = AiMessage::query()
            ->where('hotel_id', $hotel->id)
            ->where('ai_conversation_id', $incoming->ai_conversation_id)
            ->where('role', AiMessageRole::Assistant)
            ->whereNull('tool_calls')
            ->where('id', '>', $incoming->id)
            ->orderBy('id')
            ->first();

        if ($reply === null || $reply->external_message_id !== null || blank($reply->content)) {
            return;
        }

        $this->deliver($hotel, $reply, $telegram);
    }
}
