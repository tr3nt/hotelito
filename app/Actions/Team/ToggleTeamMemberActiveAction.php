<?php

declare(strict_types=1);

namespace App\Actions\Team;

use App\Models\User;
use Illuminate\Validation\ValidationException;

class ToggleTeamMemberActiveAction
{
    /**
     * Activate an inactive employee or deactivate an active one. Nobody can deactivate their own account,
     * so a hotel can never be left without an active owner.
     *
     * @throws ValidationException When a user tries to deactivate themselves.
     */
    public function handle(User $actor, User $member): User
    {
        if ($member->is_active && $member->is($actor)) {
            throw ValidationException::withMessages(['member' => __('team.cannot_deactivate_yourself')]);
        }

        $member->is_active = ! $member->is_active;
        $member->save();

        return $member;
    }
}
