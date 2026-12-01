<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * The Telegram Bot API could not do what was asked. The message is for logs and never contains the bot token
 * (the token travels in the URL, so the exceptions of the HTTP client are never chained here).
 * A queue job should retry only when `isRetryable()`: Telegram is down or rate limiting. A rejected request
 * (bad token, a user who blocked the bot) will fail the same way every time.
 */
class TelegramException extends RuntimeException
{
    public function __construct(string $message, private readonly bool $retryable, private readonly ?string $description = null)
    {
        parent::__construct($message);
    }

    public static function unreachable(): self
    {
        return new self('The Telegram Bot API is unreachable.', true);
    }

    public static function requestFailed(string $method, int $status, ?string $description): self
    {
        $detail = $description === null || $description === '' ? '' : ": {$description}";

        return new self("Telegram {$method} answered with status {$status}{$detail}.", $status >= 500 || $status === 429, $description);
    }

    /**
     * What Telegram said went wrong (e.g. "Unauthorized"), safe to show to the owner.
     */
    public function description(): ?string
    {
        return $this->description;
    }

    public function isRetryable(): bool
    {
        return $this->retryable;
    }
}
