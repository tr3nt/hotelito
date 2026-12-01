<?php

declare(strict_types=1);

namespace App\Actions\Team;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateTeamMemberAction
{
    /**
     * Update name, email, role and Telegram ID, and the password only when a new one is sent.
     *
     * @param  array{name: string, email: string, role: string, password?: string|null, telegram_chat_id?: string|null}  $data
     *
     * @throws ValidationException When the only active owner of the hotel tries to change their own role.
     */
    public function handle(User $actor, User $member, array $data): User
    {
        return DB::transaction(function () use ($actor, $member, $data): User {
            $role = UserRole::from($data['role']);

            if ($member->is($actor) && $role !== $actor->role && $this->isOnlyActiveOwner($actor)) {
                throw ValidationException::withMessages(['role' => __('team.last_owner_role')]);
            }

            $member->name = $data['name'];
            $member->email = $data['email'];
            $member->role = $role;
            if (array_key_exists('telegram_chat_id', $data)) {
                $member->telegram_chat_id = filled($data['telegram_chat_id']) ? $data['telegram_chat_id'] : null;
            }

            if (! empty($data['password'])) {
                $member->password = $data['password'];
            }

            $member->save();

            return $member;
        });
    }

    /**
     * Whether nobody else could run the hotel if this owner stopped being one.
     */
    private function isOnlyActiveOwner(User $user): bool
    {
        if ($user->role !== UserRole::Owner) {
            return false;
        }

        return ! User::query()
            ->where('hotel_id', $user->hotel_id)
            ->where('role', UserRole::Owner)
            ->where('is_active', true)
            ->whereKeyNot($user->id)
            ->exists();
    }
}
