<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessIncomingWhatsAppMessageJob;
use App\Models\Hotel;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Public webhook of the WhatsApp Cloud API (Meta). No session, no CSRF: it is protected by the verify token
 * when Meta subscribes it and by the HMAC signature of every notification.
 */
class WhatsAppWebhookController extends Controller
{
    /**
     * Meta's subscription handshake: echo the challenge if the verify token is the one we expect.
     */
    public function verify(Request $request): Response
    {
        $expected = (string) config('services.whatsapp.verify_token');
        $given = $request->string('hub_verify_token')->toString();

        abort_unless(
            $expected !== ''
                && $request->string('hub_mode')->toString() === 'subscribe'
                && hash_equals($expected, $given),
            403,
        );

        return response($request->string('hub_challenge')->toString(), 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * Answer Meta right away and leave the real work to the queue.
     */
    public function receive(Request $request): Response
    {
        $this->ensureSignatureIsValid($request);

        /** @var array<string, Hotel|null> $hotels */
        $hotels = [];

        foreach ($this->incomingMessages($request->json()->all()) as $message) {
            $hotels[$message['phone_number_id']] ??= Hotel::query()
                ->where('is_active', true)
                ->where('whatsapp_enabled', true)
                ->where('whatsapp_phone_number_id', $message['phone_number_id'])
                ->first();

            $hotel = $hotels[$message['phone_number_id']];

            if ($hotel === null) {
                continue;
            }

            ProcessIncomingWhatsAppMessageJob::dispatch(
                $hotel->id,
                $message['from'],
                $message['contact_name'],
                $message['id'],
                $message['type'],
                $message['text'],
            );
        }

        return response('EVENT_RECEIVED', 200);
    }

    /**
     * Meta signs the raw body with the app secret. When a secret is configured, an unsigned or wrongly signed
     * notification is rejected.
     */
    private function ensureSignatureIsValid(Request $request): void
    {
        $secret = (string) config('services.whatsapp.app_secret');

        if ($secret === '') {
            return;
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        abort_unless(hash_equals($expected, (string) $request->header('X-Hub-Signature-256', '')), 403);
    }

    /**
     * The guest messages inside `entry[].changes[].value`. Delivery statuses (sent, delivered, read) carry
     * no `messages` and are ignored.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array{phone_number_id: string, from: string, id: string, type: string, text: string|null, contact_name: string|null}>
     */
    private function incomingMessages(array $payload): array
    {
        $messages = [];

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) data_get($entry, 'changes', []) as $change) {
                $value = data_get($change, 'value');
                $phoneNumberId = data_get($value, 'metadata.phone_number_id');

                if (! is_array($value) || ! is_scalar($phoneNumberId) || (string) $phoneNumberId === '') {
                    continue;
                }

                $contacts = [];

                foreach ((array) ($value['contacts'] ?? []) as $contact) {
                    if (is_scalar(data_get($contact, 'wa_id'))) {
                        $contacts[(string) data_get($contact, 'wa_id')] = data_get($contact, 'profile.name');
                    }
                }

                foreach ((array) ($value['messages'] ?? []) as $message) {
                    $id = data_get($message, 'id');
                    $from = data_get($message, 'from');

                    if (! is_scalar($id) || ! is_scalar($from) || (string) $id === '' || (string) $from === '') {
                        continue;
                    }

                    $name = $contacts[(string) $from] ?? null;
                    $text = data_get($message, 'text.body');
                    $type = data_get($message, 'type');

                    $messages[] = [
                        'phone_number_id' => (string) $phoneNumberId,
                        'from' => (string) $from,
                        'id' => (string) $id,
                        'type' => is_string($type) && $type !== '' ? $type : 'unknown',
                        'text' => is_string($text) ? $text : null,
                        'contact_name' => is_string($name) && $name !== '' ? $name : null,
                    ];
                }
            }
        }

        return $messages;
    }
}
