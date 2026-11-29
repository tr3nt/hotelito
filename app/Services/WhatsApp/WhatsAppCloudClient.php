<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Exceptions\WhatsAppException;
use App\Models\Hotel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Sends messages through the WhatsApp Cloud API of Meta, with the phone number and the token of one hotel.
 */
class WhatsAppCloudClient
{
    /**
     * WhatsApp text messages are limited to 4,096 characters.
     */
    private const MAX_BODY_LENGTH = 4096;

    /**
     * Send a plain text message and return the id Meta gave it (the "wamid").
     *
     * @throws WhatsAppException With `isRetryable()` true when Meta fails (5xx), rate limits (429) or cannot be reached.
     */
    public function sendText(Hotel $hotel, string $to, string $body): string
    {
        $phoneNumberId = $hotel->whatsapp_phone_number_id;
        $token = $hotel->whatsapp_access_token;

        if (blank($phoneNumberId) || blank($token)) {
            throw WhatsAppException::notConfigured($hotel->id);
        }

        $url = sprintf(
            'https://graph.facebook.com/%s/%s/messages',
            config('services.whatsapp.graph_version'),
            $phoneNumberId,
        );

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->post($url, [
                    'messaging_product' => 'whatsapp',
                    'to' => $to,
                    'type' => 'text',
                    'text' => ['body' => mb_substr($body, 0, self::MAX_BODY_LENGTH)],
                ]);
        } catch (ConnectionException $exception) {
            throw WhatsAppException::unreachable($exception);
        }

        if ($response->failed()) {
            throw WhatsAppException::requestFailed($response->status(), $response->json('error.message'));
        }

        return (string) ($response->json('messages.0.id') ?? 'sent');
    }
}
