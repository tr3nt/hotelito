<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * The AI provider could not answer. The message is safe to show to the user (es-MX).
 */
class OpenRouterException extends RuntimeException
{
    public static function notConfigured(): self
    {
        return new self(__('ai.errors.not_configured'));
    }

    public static function unreachable(Throwable $previous): self
    {
        return new self(__('ai.errors.unreachable'), 0, $previous);
    }

    public static function requestFailed(int $status): self
    {
        return new self(__('ai.errors.request_failed', ['status' => $status]));
    }

    public static function invalidResponse(): self
    {
        return new self(__('ai.errors.invalid_response'));
    }
}
