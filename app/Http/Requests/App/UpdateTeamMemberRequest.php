<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Validation\Rules\Unique;

class UpdateTeamMemberRequest extends StoreTeamMemberRequest
{
    /**
     * The member being edited may keep their own email.
     */
    protected function uniqueEmailRule(): Unique
    {
        return parent::uniqueEmailRule()->ignore($this->route('member'));
    }

    /**
     * The member being edited may keep their own Telegram ID.
     */
    protected function uniqueTelegramChatIdRule(): Unique
    {
        return parent::uniqueTelegramChatIdRule()->ignore($this->route('member'));
    }

    /**
     * The password is only changed when a new one is typed; an empty field leaves it as it is.
     *
     * @return array<int, string>
     */
    protected function passwordRules(): array
    {
        return ['nullable', 'string', 'min:8', 'max:255'];
    }
}
