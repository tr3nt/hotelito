<?php

declare(strict_types=1);

namespace App\Actions\Team;

use App\Enums\UserRole;
use App\Models\User;

class CreateTeamMemberAction
{
    /**
     * Add an employee to the hotel of the owner who creates it. The hotel never comes from the input.
     *
     * @param  array{name: string, email: string, role: string, password: string, telegram_chat_id?: string|null}  $data
     */
    public function handle(User $owner, array $data): User
    {
        $member = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);
        $member->hotel_id = $owner->hotel_id;
        $member->role = UserRole::from($data['role']);
        $member->is_active = true;
        $member->telegram_chat_id = filled($data['telegram_chat_id'] ?? null) ? $data['telegram_chat_id'] : null;
        $member->save();

        return $member;
    }
}
