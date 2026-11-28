<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Roles of the OpenAI-compatible chat format.
 */
enum AiMessageRole: string
{
    case User = 'user';
    case Assistant = 'assistant';
    case Tool = 'tool';
}
