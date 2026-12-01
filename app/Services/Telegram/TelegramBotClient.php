<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Exceptions\TelegramException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Talks to the Telegram Bot API with the token of one hotel's bot. The token is always passed in: this class
 * keeps no state and never logs it.
 */
class TelegramBotClient
{
    private const API_URL = 'https://api.telegram.org';

    /**
     * Telegram accepts up to 4,096 characters per message; a margin keeps every chunk safely under it.
     */
    private const MAX_MESSAGE_LENGTH = 4000;

    /**
     * Send a plain text message. A longer text goes out as several messages, split at line breaks or spaces when possible.
     *
     * @throws TelegramException With `isRetryable()` true when Telegram fails (5xx), rate limits (429) or cannot be reached.
     */
    public function sendMessage(string $token, string $chatId, string $text): void
    {
        foreach ($this->chunks($text) as $chunk) {
            $this->call($token, 'sendMessage', [
                'chat_id' => $chatId,
                'text' => $chunk,
                'link_preview_options' => ['is_disabled' => true],
            ]);
        }
    }

    /**
     * Point the bot to the hotel's webhook. Telegram sends `$secretToken` back in the `X-Telegram-Bot-Api-Secret-Token`
     * header of every update, and only sends `message` updates.
     *
     * @return array<string, mixed> Telegram's answer.
     *
     * @throws TelegramException
     */
    public function setWebhook(string $token, string $url, string $secretToken): array
    {
        return $this->call($token, 'setWebhook', [
            'url' => $url,
            'secret_token' => $secretToken,
            'allowed_updates' => ['message'],
        ]);
    }

    /**
     * Stop Telegram from sending updates to the hotel.
     *
     * @throws TelegramException
     */
    public function deleteWebhook(string $token): void
    {
        $this->call($token, 'deleteWebhook', []);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws TelegramException
     */
    private function call(string $token, string $method, array $payload): array
    {
        try {
            $response = Http::acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->post(self::API_URL.'/bot'.$token.'/'.$method, $payload);
        } catch (ConnectionException) {
            // The exception message carries the URL, and with it the token: it is left out on purpose.
            throw TelegramException::unreachable();
        }

        if ($response->failed() || $response->json('ok') === false) {
            throw TelegramException::requestFailed($method, $response->status(), $response->json('description'));
        }

        return (array) $response->json();
    }

    /**
     * @return list<string>
     */
    private function chunks(string $text): array
    {
        $text = trim($text);
        $chunks = [];

        while (mb_strlen($text) > self::MAX_MESSAGE_LENGTH) {
            $head = mb_substr($text, 0, self::MAX_MESSAGE_LENGTH);
            $cut = mb_strrpos($head, "\n");

            if ($cut === false || $cut < self::MAX_MESSAGE_LENGTH / 2) {
                $cut = mb_strrpos($head, ' ');
            }

            if ($cut === false || $cut < self::MAX_MESSAGE_LENGTH / 2) {
                $cut = self::MAX_MESSAGE_LENGTH;
            }

            $chunks[] = rtrim(mb_substr($text, 0, $cut));
            $text = ltrim(mb_substr($text, $cut));
        }

        if ($text !== '') {
            $chunks[] = $text;
        }

        return $chunks;
    }
}
