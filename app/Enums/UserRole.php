<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Receptionist = 'receptionist';
    case Housekeeping = 'housekeeping';
    case Accountant = 'accountant';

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
            self::Housekeeping => 'info',
            self::Accountant => 'success',
        };
    }

    /**
     * The single place where the permission matrix is defined.
     *
     * - Owner: everything, including the team.
     * - Manager: the whole daily operation, including staff pay, expenses, the balance, the supplies catalog, the public API of the hotel's website and the hotel logo, but not the team or the hotel settings.
     * - Receptionist: front-desk work. No room setup, no guest deletion, no refunds, no payment deletion.
     * - Housekeeping: only the cleaning board (`/app/housekeeping`). No front-desk access.
     * - Accountant: only invoices (`/app/invoices`): income and expense CFDI and the quick converter. Not even the cleaning board.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => Permission::cases(),
            self::Manager => [
                Permission::AccessFrontDesk,
                Permission::ManageRooms,
                Permission::DeleteGuests,
                Permission::RefundPayments,
                Permission::DeletePayments,
                Permission::ManageStaff,
                Permission::ManageExpenses,
                Permission::ManageSupplies,
                Permission::ManagePublicApi,
                Permission::ManageLogo,
                Permission::AccessHousekeepingBoard,
                Permission::AccessInvoices,
                Permission::ManageInvoices,
            ],
            self::Receptionist => [Permission::AccessFrontDesk, Permission::AccessHousekeepingBoard, Permission::AccessInvoices],
            self::Housekeeping => [Permission::AccessHousekeepingBoard],
            self::Accountant => [Permission::AccessInvoices, Permission::ManageInvoices],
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
     * Every row has a boolean per role value, so adding a role adds a column.
     *
     * @return list<array<string, bool|string>>
     */
    public static function permissionMatrix(): array
    {
        // Front-desk work, available to every role that can access the front desk.
        $frontDesk = ['view_reservations', 'room_status', 'guests', 'record_payments'];
        $rows = [];

        foreach ($frontDesk as $key) {
            $rows[] = self::matrixRow(__('team.capabilities.'.$key), fn (self $role): bool => $role->can(Permission::AccessFrontDesk));
        }

        foreach (Permission::cases() as $permission) {
            $rows[] = self::matrixRow(__('team.capabilities.'.$permission->value), fn (self $role): bool => $role->can($permission));
        }

        return $rows;
    }

    /**
     * @param  callable(self): bool  $allowed
     * @return array<string, bool|string>
     */
    private static function matrixRow(string $label, callable $allowed): array
    {
        $row = ['label' => $label];

        foreach (self::cases() as $role) {
            $row[$role->value] = $allowed($role);
        }

        return $row;
    }
}
