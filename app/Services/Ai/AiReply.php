<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\AiMessage;

/**
 * The answer to one message: the assistant's reply and the instructions for the browser its tools produced.
 */
final readonly class AiReply
{
    /**
     * @param  list<array{type: string, url: string, label: string}>  $clientActions
     */
    public function __construct(
        public AiMessage $message,
        public array $clientActions = [],
    ) {}
}
