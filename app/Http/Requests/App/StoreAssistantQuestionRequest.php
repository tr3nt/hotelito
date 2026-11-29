<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Contracts\Validation\Validator;

/**
 * A question typed in the dashboard's AI assistant. The conversation is the hotel's active one,
 * or a new one when there is none, so there is no conversation in the route to check.
 */
class StoreAssistantQuestionRequest extends StoreAiMessageRequest
{
    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [];
    }
}
