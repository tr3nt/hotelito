<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Team\CreateTeamMemberAction;
use App\Actions\Team\ToggleTeamMemberActiveAction;
use App\Actions\Team\UpdateTeamMemberAction;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreTeamMemberRequest;
use App\Http\Requests\App\UpdateTeamMemberRequest;
use App\Http\Resources\TeamMemberResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Team management. Only owners reach it (`can:manage_team`), and `{member}` only resolves
 * to users of the owner's own hotel.
 */
class TeamController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $owner */
        $owner = $request->user();

        $roleOrder = array_flip(array_map(fn (UserRole $role) => $role->value, UserRole::cases()));

        $members = User::query()
            ->where('hotel_id', $owner->hotel_id)
            ->get()
            ->sortBy([
                fn (User $a, User $b) => $roleOrder[$a->role->value] <=> $roleOrder[$b->role->value],
                fn (User $a, User $b) => strcasecmp($a->name, $b->name),
            ])
            ->values();

        return Inertia::render('App/Team/Index', [
            'members' => TeamMemberResource::collection($members)->resolve($request),
            'roles' => UserRole::options(),
            'permissionMatrix' => UserRole::permissionMatrix(),
        ]);
    }

    public function store(StoreTeamMemberRequest $request, CreateTeamMemberAction $createMember): RedirectResponse
    {
        $member = $createMember->handle($request->user(), $request->validated());

        return back(fallback: route('app.team.index'))
            ->with('success', __('team.member_created', ['name' => $member->name, 'role' => mb_strtolower($member->role->label())]));
    }

    public function update(UpdateTeamMemberRequest $request, User $member, UpdateTeamMemberAction $updateMember): RedirectResponse
    {
        $member = $updateMember->handle($request->user(), $member, $request->validated());

        return back(fallback: route('app.team.index'))
            ->with('success', __('team.member_updated', ['name' => $member->name]));
    }

    public function toggleActive(Request $request, User $member, ToggleTeamMemberActiveAction $toggleActive): RedirectResponse
    {
        $member = $toggleActive->handle($request->user(), $member);

        return back(fallback: route('app.team.index'))
            ->with('success', __($member->is_active ? 'team.member_activated' : 'team.member_deactivated', ['name' => $member->name]));
    }
}
