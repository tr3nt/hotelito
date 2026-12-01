<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessIncomingTelegramUpdateJob;
use App\Models\Hotel;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Public webhook of a hotel's Telegram bot. No session and no CSRF: Telegram proves it is the caller by sending the
 * hotel's secret in the `X-Telegram-Bot-Api-Secret-Token` header. Every failure is a plain 403, so nobody can tell
 * which hotels exist or have Telegram turned on.
 */
class TelegramWebhookController extends Controller
{
    /**
     * Answer Telegram right away and leave the real work to the queue.
     */
    public function receive(Request $request, int $hotel): Response
    {
        $hotel = Hotel::query()
            ->whereKey($hotel)
            ->where('is_active', true)
            ->where('telegram_enabled', true)
            ->first();

        $secret = $hotel?->telegram_webhook_secret;

        abort_unless(
            $hotel !== null
                && filled($secret)
                && hash_equals((string) $secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '')),
            403,
        );

        $update = $this->incomingMessage($request->json()->all());

        if ($update !== null) {
            ProcessIncomingTelegramUpdateJob::dispatch(
                $hotel->id,
                $update['chat_id'],
                $update['update_id'],
                $update['text'],
                $update['contact_name'],
            );
        }

        return response('OK', 200);
    }

    /**
     * The private chat message of an update. Edits, callbacks, channel posts and group chats are ignored.
     *
     * @param  array<string, mixed>  $payload
     * @return array{update_id: string, chat_id: string, text: string|null, contact_name: string|null}|null
     */
    private function incomingMessage(array $payload): ?array
    {
        $updateId = $payload['update_id'] ?? null;
        $chatId = data_get($payload, 'message.chat.id');

        if (! is_int($updateId) || ! is_int($chatId) || data_get($payload, 'message.chat.type', 'private') !== 'private') {
            return null;
        }

        $text = data_get($payload, 'message.text');
        $name = trim(implode(' ', array_filter([
            data_get($payload, 'message.from.first_name'),
            data_get($payload, 'message.from.last_name'),
        ], is_string(...))));

        if ($name === '') {
            $username = data_get($payload, 'message.from.username');
            $name = is_string($username) ? $username : '';
        }

        return [
            'update_id' => (string) $updateId,
            'chat_id' => (string) $chatId,
            'text' => is_string($text) ? $text : null,
            'contact_name' => $name === '' ? null : mb_substr($name, 0, 255),
        ];
    }
}
