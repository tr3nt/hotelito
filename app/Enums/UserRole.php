<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Receptionist = 'receptionist';

    /**
     * Human-readable role name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.user_role.'.$this->value);
    }

    /**
     * One sentence that tells what the role can do (es-MX).
     */
    public function description(): string
    {
        return __('enums.user_role_description.'.$this->value);
    }

    /**
     * Vuetify theme color used to render the role.
     */
    public function color(): string
    {
        return match ($this) {
            self::Owner => 'primary',
            self::Manager => 'secondary',
            self::Receptionist => 'accent',
        };
    }

    /**
     * The single place where the permission matrix is defined.
     *
     * - Owner: everything, including the team.
     * - Manager: the whole daily operation, including staff pay, but not the team or the hotel settings.
     * - Receptionist: front-desk work. No room setup, no guest deletion, no refunds, no payment deletion.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => Permission::cases(),
            self::Manager => [
                Permission::ManageRooms,
                Permission::DeleteGuests,
                Permission::RefundPayments,
                Permission::DeletePayments,
                Permission::ManageStaff,
            ],
            self::Receptionist => [],
        };
    }

    public function can(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Options for select inputs in the frontend.
     *
     * @return list<array{value: string, label: string, description: string, color: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $role): array => [
                'value' => $role->value,
                'label' => $role->label(),
                'description' => $role->description(),
                'color' => $role->color(),
            ],
            self::cases(),
        );
    }

    /**
     * What each role can do, one row per capability, to explain the differences at a glance.
     *
     * @return list<array{label: string, owner: bool, manager: bool, receptionist: bool}>
     */
    public static function permissionMatrix(): array
    {
        $everyone = ['view_reservations', 'room_status', 'guests', 'record_payments'];

        $rows = [];

        foreach ($everyone as $key) {
            $rows[] = [
                'label' => __('team.capabilities.'.$key),
                'owner' => true,
                'manager' => true,
                'receptionist' => true,
            ];
        }

        foreach (Permission::cases() as $permission) {
            $rows[] = [
                'label' => __('team.capabilities.'.$permission->value),
                'owner' => self::Owner->can($permission),
                'manager' => self::Manager->can($permission),
                'receptionist' => self::Receptionist->can($permission),
            ];
        }

        return $rows;
    }
}
