<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiConversationChannel;
use App\Enums\AiConversationStatus;
use App\Enums\AiMessageRole;
use App\Exceptions\OpenRouterException;
use App\Exceptions\WhatsAppException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Hotel;
use App\Services\Ai\AiReceptionistService;
use App\Services\WhatsApp\WhatsAppCloudClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Handles one message a guest sent to a hotel's WhatsApp number: stores it in the guest's conversation and,
 * when the AI receptionist is in charge, answers it through the WhatsApp Cloud API.
 *
 * It runs outside any session, so every query filters by the hotel explicitly. Meta retries webhooks and the
 * queue retries failures, so it is idempotent: the same WhatsApp message id is never answered twice.
 */
class ProcessIncomingWhatsAppMessageJob implements ShouldQueue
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

    public function __construct(
        public readonly int $hotelId,
        public readonly string $fromPhone,
        public readonly ?string $contactName,
        public readonly string $externalMessageId,
        public readonly string $messageType,
        public readonly ?string $textBody,
    ) {}

    public function handle(AiReceptionistService $receptionist, WhatsAppCloudClient $whatsapp): void
    {
        $hotel = Hotel::query()
            ->whereKey($this->hotelId)
            ->where('is_active', true)
            ->where('whatsapp_enabled', true)
            ->first();

        // The hotel may have switched WhatsApp off between the webhook and now.
        if ($hotel === null) {
            return;
        }

        // One message at a time per guest: two quick messages never open two conversations or run the AI twice.
        $lock = Cache::lock("whatsapp:{$hotel->id}:{$this->fromPhone}", 240);
        $lock->block(30);

        try {
            $this->process($hotel, $receptionist, $whatsapp);
        } catch (WhatsAppException $exception) {
            // Meta being down or rate limiting is worth retrying; a rejected request fails the same way every time.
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
     * After the last attempt, tell the guest something went wrong instead of leaving them without an answer.
     */
    public function failed(Throwable $exception): void
    {
        if (! $exception instanceof OpenRouterException) {
            return;
        }

        try {
            $hotel = Hotel::query()->whereKey($this->hotelId)->where('whatsapp_enabled', true)->first();

            if ($hotel !== null) {
                app(WhatsAppCloudClient::class)->sendText($hotel, $this->fromPhone, __('ai.fallback_reply'));
            }
        } catch (Throwable $sendFailure) {
            report($sendFailure);
        }
    }

    private function process(Hotel $hotel, AiReceptionistService $receptionist, WhatsAppCloudClient $whatsapp): void
    {
        $incoming = AiMessage::query()
            ->where('hotel_id', $hotel->id)
            ->where('role', AiMessageRole::User)
            ->where('external_message_id', $this->externalMessageId)
            ->first();

        // A repeated message is never processed again. The only thing that can still be pending is a
        // reply that was stored but could not be delivered on a previous attempt.
        if ($incoming !== null) {
            $this->deliverPendingReply($hotel, $incoming, $whatsapp);

            return;
        }

        $conversation = $this->conversation($hotel);

        // A person took over: keep the guest's message for them, and let the AI stay quiet.
        if ($conversation->status === AiConversationStatus::HandedOff) {
            $conversation->addMessage(AiMessageRole::User, [
                'content' => $this->incomingText(),
                'external_message_id' => $this->externalMessageId,
            ]);

            return;
        }

        if ($this->messageType !== 'text' || blank($this->textBody)) {
            $conversation->addMessage(AiMessageRole::User, [
                'content' => $this->incomingText(),
                'external_message_id' => $this->externalMessageId,
            ]);

            $reply = $conversation->addMessage(AiMessageRole::Assistant, ['content' => __('whatsapp.unsupported_reply')]);
            $this->deliver($hotel, $reply, $whatsapp);

            return;
        }

        $reply = $receptionist->reply($conversation, trim((string) $this->textBody), $this->externalMessageId)->message;

        $this->deliver($hotel, $reply, $whatsapp);
    }

    /**
     * The guest's open conversation with this hotel, or a new one.
     */
    private function conversation(Hotel $hotel): AiConversation
    {
        $conversation = AiConversation::query()
            ->where('hotel_id', $hotel->id)
            ->where('channel', AiConversationChannel::Whatsapp)
            ->where('external_id', $this->fromPhone)
            ->where('status', '!=', AiConversationStatus::Closed)
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->first();

        if ($conversation === null) {
            $conversation = new AiConversation([
                'channel' => AiConversationChannel::Whatsapp,
                'external_id' => $this->fromPhone,
                'guest_name' => $this->contactName,
                'guest_phone' => '+'.$this->fromPhone,
                'status' => AiConversationStatus::Active,
                'last_message_at' => now(),
            ]);
            $conversation->hotel_id = $hotel->id;
            $conversation->save();
        } elseif (blank($conversation->guest_name) && filled($this->contactName)) {
            $conversation->update(['guest_name' => $this->contactName]);
        }

        return $conversation;
    }

    /**
     * What is stored for the guest's message: their text, or a short note when it was not text.
     */
    private function incomingText(): string
    {
        if ($this->messageType === 'text' && filled($this->textBody)) {
            return trim((string) $this->textBody);
        }

        $type = substr((string) preg_replace('/[^a-z_]/', '', strtolower($this->messageType)), 0, 30);

        return __('whatsapp.unsupported_note', ['type' => $type === '' ? 'desconocido' : $type]);
    }

    /**
     * Send a stored reply to the guest and remember the id WhatsApp gave it.
     */
    private function deliver(Hotel $hotel, AiMessage $reply, WhatsAppCloudClient $whatsapp): void
    {
        $reply->external_message_id = $whatsapp->sendText($hotel, $this->fromPhone, (string) $reply->content);
        $reply->save();
    }

    /**
     * Send the answer to an already stored guest message when it was never delivered.
     */
    private function deliverPendingReply(Hotel $hotel, AiMessage $incoming, WhatsAppCloudClient $whatsapp): void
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

        $this->deliver($hotel, $reply, $whatsapp);
    }
}
