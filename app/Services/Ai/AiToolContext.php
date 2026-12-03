<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\User;

/**
 * Who is asking and what the tools have done while answering one message.
 *
 * A fresh context is created for each message, so its counters never carry over to the next one.
 * Channels without a signed-in person (WhatsApp) use a context without a user.
 */
class AiToolContext
{
    /**
     * Instructions for the browser produced by the tools of this message: `navigate` (url, label) and
     * `start_tour` (tour_id, url).
     *
     * @var list<array<string, string>>
     */
    public array $clientActions = [];

    /**
     * Report emails already sent while answering this message.
     */
    public int $reportEmailsSent = 0;

    /**
     * @param  User|null  $user  The team member writing to the assistant, or null for channels without one.
     * @param  bool  $canNavigate  Whether the screen in use can follow a `navigate` action.
     */
    public function __construct(
        public readonly ?User $user = null,
        public readonly bool $canNavigate = true,
    ) {}
}
