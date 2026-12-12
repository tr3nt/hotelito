<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\Permission;
use App\Models\User;

/**
 * The sections of the panel the AI assistant can open, and who may open each one.
 *
 * This is a strict allowlist: the model only sends a key from it, never a URL. The permissions are the
 * same ones the routes ask for, so the assistant can never open a page the person could not open themselves.
 */
class AiNavigation
{
    /**
     * Route of each section with the permissions needed to enter it. Housekeeping and its supplies tab are open to every role.
     *
     * @var array<string, array{route: string, query: array<string, string>, permissions: list<Permission>}>
     */
    private const SECTIONS = [
        'dashboard' => ['route' => 'app.dashboard', 'query' => [], 'permissions' => [Permission::AccessFrontDesk]],
        'reservations' => ['route' => 'app.reservations.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk]],
        'rooms' => ['route' => 'app.rooms.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk]],
        'room_types' => ['route' => 'app.room-types.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk]],
        'spaces' => ['route' => 'app.spaces.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk, Permission::ManageRooms]],
        'space_types' => ['route' => 'app.space-types.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk, Permission::ManageRooms]],
        'space_bookings' => ['route' => 'app.space-bookings.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk]],
        'seasonal_rates' => ['route' => 'app.seasonal-rates.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk]],
        'guests' => ['route' => 'app.guests.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk]],
        'payments' => ['route' => 'app.payments.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk]],
        'cash_shifts' => ['route' => 'app.cash-shifts.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk]],
        'invoices' => ['route' => 'app.invoices.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk, Permission::AccessInvoices]],
        'invoice_converter' => ['route' => 'app.invoices.index', 'query' => ['tab' => 'converter'], 'permissions' => [Permission::AccessFrontDesk, Permission::AccessInvoices]],
        'expenses' => ['route' => 'app.expenses.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk, Permission::ManageExpenses]],
        'balance' => ['route' => 'app.balance.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk, Permission::ManageExpenses]],
        'staff' => ['route' => 'app.staff.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk, Permission::ManageStaff]],
        'housekeeping' => ['route' => 'app.housekeeping.index', 'query' => [], 'permissions' => [Permission::AccessHousekeepingBoard]],
        'supplies' => ['route' => 'app.housekeeping.index', 'query' => ['tab' => 'supplies'], 'permissions' => [Permission::AccessHousekeepingBoard]],
        'team' => ['route' => 'app.team.index', 'query' => [], 'permissions' => [Permission::AccessFrontDesk, Permission::ManageTeam]],
        'settings' => ['route' => 'app.settings.edit', 'query' => [], 'permissions' => [Permission::AccessFrontDesk, Permission::ManageSettings]],
    ];

    /**
     * The keys the model can ask for.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys(self::SECTIONS);
    }

    public function exists(string $section): bool
    {
        return isset(self::SECTIONS[$section]);
    }

    /**
     * Whether this person can open the section: they belong to a hotel with a role that has every permission it needs.
     */
    public function canOpen(User $user, string $section): bool
    {
        if (! $this->exists($section) || $user->hotel_id === null || $user->role === null) {
            return false;
        }

        foreach (self::SECTIONS[$section]['permissions'] as $permission) {
            if (! $user->can($permission->value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Relative URL of the section, e.g. `/app/housekeeping?tab=supplies`.
     */
    public function url(string $section): string
    {
        return route(self::SECTIONS[$section]['route'], self::SECTIONS[$section]['query'], false);
    }

    /**
     * The name of the section as the menu shows it (es-MX).
     */
    public function label(string $section): string
    {
        return __('ai.sections.'.$section);
    }
}
