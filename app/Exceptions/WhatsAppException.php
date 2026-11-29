<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * WhatsApp Cloud API could not deliver a message. The message is for logs (it never contains the token).
 * A queue job should retry only when `isRetryable()`: Meta is down or rate limiting. A rejected request
 * (bad token, bad number) will fail the same way every time.
 */
class WhatsAppException extends RuntimeException
{
    public function __construct(string $message, private readonly bool $retryable, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function notConfigured(int $hotelId): self
    {
        return new self("WhatsApp is not configured for hotel {$hotelId}: the phone number id or the access token is missing.", false);
    }

    public static function unreachable(Throwable $previous): self
    {
        return new self('WhatsApp Cloud API is unreachable: '.$previous->getMessage(), true, $previous);
    }

    public static function requestFailed(int $status, ?string $metaMessage): self
    {
        $detail = $metaMessage === null || $metaMessage === '' ? '' : ": {$metaMessage}";

        return new self("WhatsApp Cloud API answered with status {$status}{$detail}.", $status >= 500 || $status === 429);
    }

    public function isRetryable(): bool
    {
        return $this->retryable;
    }
}
