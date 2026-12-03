<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\Permission;
use App\Models\User;

/**
 * The step-by-step tours the AI assistant can start in the browser (their steps live in `resources/js/tours/guidedTours.js`).
 *
 * Each tour belongs to a section of the panel and uses that section's rules from `AiNavigation`, so the assistant can
 * never open a screen the person could not open. A tour can ask for one more permission when its only purpose is
 * a button that role does not get (creating rooms).
 */
class AiGuidedTours
{
    /**
     * Tour => the section it runs in and the extra permissions its action needs.
     *
     * @var array<string, array{section: string, permissions: list<Permission>}>
     */
    private const TOURS = [
        'create_reservation' => ['section' => 'reservations', 'permissions' => []],
        'add_guest' => ['section' => 'guests', 'permissions' => []],
        'manage_supplies' => ['section' => 'supplies', 'permissions' => []],
        'add_room' => ['section' => 'rooms', 'permissions' => [Permission::ManageRooms]],
        'record_expense' => ['section' => 'expenses', 'permissions' => []],
    ];

    public function __construct(private AiNavigation $navigation) {}

    /**
     * The ids the model can ask for.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys(self::TOURS);
    }

    public function exists(string $tour): bool
    {
        return isset(self::TOURS[$tour]);
    }

    /**
     * Whether this person can open the tour's section and use what the tour teaches.
     */
    public function canStart(User $user, string $tour): bool
    {
        if (! $this->exists($tour) || ! $this->navigation->canOpen($user, self::TOURS[$tour]['section'])) {
            return false;
        }

        foreach (self::TOURS[$tour]['permissions'] as $permission) {
            if (! $user->can($permission->value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Relative URL of the page where the tour runs, e.g. `/app/housekeeping?tab=supplies`.
     */
    public function url(string $tour): string
    {
        return $this->navigation->url(self::TOURS[$tour]['section']);
    }

    /**
     * The name of the tour's section as the menu shows it (es-MX).
     */
    public function label(string $tour): string
    {
        return $this->navigation->label(self::TOURS[$tour]['section']);
    }
}
