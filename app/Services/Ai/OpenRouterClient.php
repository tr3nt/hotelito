<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Exceptions\OpenRouterException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Minimal OpenRouter client for OpenAI-compatible chat completions with tool calling.
 */
class OpenRouterClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.openrouter.api_key'));
    }

    /**
     * Send the conversation to the model and return its next message.
     *
     * @param  list<array<string, mixed>>  $messages  OpenAI-compatible messages.
     * @param  list<array<string, mixed>>  $tools  OpenAI-compatible tool definitions. Empty forces a text answer.
     * @return array{content: string|null, tool_calls: list<array{id: string, type: string, function: array{name: string, arguments: string}}>}
     *
     * @throws OpenRouterException When the key is missing, the network fails or the response is not usable.
     */
    public function chat(array $messages, array $tools = []): array
    {
        if (! $this->isConfigured()) {
            throw OpenRouterException::notConfigured();
        }

        $payload = [
            'model' => config('services.openrouter.model'),
            'messages' => $messages,
            'temperature' => 0.3,
        ];

        if ($tools !== []) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = 'auto';
        }

        try {
            $response = Http::baseUrl((string) config('services.openrouter.base_url'))
                ->withToken((string) config('services.openrouter.api_key'))
                ->withHeaders([
                    'HTTP-Referer' => (string) config('app.url'),
                    'X-Title' => 'Hotelito',
                ])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(30)
                ->post('/chat/completions', $payload);
        } catch (ConnectionException $exception) {
            Log::warning('OpenRouter is unreachable.', ['error' => $exception->getMessage()]);

            throw OpenRouterException::unreachable($exception);
        }

        if ($response->failed()) {
            Log::warning('OpenRouter request failed.', [
                'status' => $response->status(),
                'error' => $response->json('error.message'),
            ]);

            throw OpenRouterException::requestFailed($response->status());
        }

        $message = $response->json('choices.0.message');

        if (! is_array($message)) {
            Log::warning('OpenRouter returned an unexpected body.', ['error' => $response->json('error.message')]);

            throw OpenRouterException::invalidResponse();
        }

        return [
            'content' => is_string($message['content'] ?? null) ? $message['content'] : null,
            'tool_calls' => $this->normalizeToolCalls($message['tool_calls'] ?? []),
        ];
    }

    /**
     * @return list<array{id: string, type: string, function: array{name: string, arguments: string}}>
     */
    private function normalizeToolCalls(mixed $toolCalls): array
    {
        if (! is_array($toolCalls)) {
            return [];
        }

        $normalized = [];

        foreach ($toolCalls as $toolCall) {
            $name = $toolCall['function']['name'] ?? null;

            if (! is_array($toolCall) || ! is_string($name) || $name === '') {
                continue;
            }

            $arguments = $toolCall['function']['arguments'] ?? '{}';

            $normalized[] = [
                'id' => is_string($toolCall['id'] ?? null) && $toolCall['id'] !== '' ? $toolCall['id'] : 'call_'.Str::random(12),
                'type' => 'function',
                'function' => [
                    'name' => $name,
                    'arguments' => is_string($arguments) ? $arguments : (string) json_encode($arguments),
                ],
            ];
        }

        return $normalized;
    }
}
