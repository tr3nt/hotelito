<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Abilities that only some roles have. Housekeeping staff only get the cleaning board, so everything
 * that belongs to the front desk (home, calendar, reservations, guests, payments, cash register and
 * the room lists) is behind `AccessFrontDesk`. The cleaning board is behind `AccessHousekeepingBoard`, which every
 * role has except accounting, who only works with invoices.
 *
 * Each case is also a Laravel gate, so it works with `can:` middleware, `$user->can()` and `auth.can` in Vue.
 */
enum Permission: string
{
    case AccessFrontDesk = 'access_front_desk';
    case ManageTeam = 'manage_team';
    case ManageRooms = 'manage_rooms';
    case DeleteGuests = 'delete_guests';
    case RefundPayments = 'refund_payments';
    case DeletePayments = 'delete_payments';
    case ManageSettings = 'manage_settings';
    case ManageStaff = 'manage_staff';
    case ManageExpenses = 'manage_expenses';
    case ManageSupplies = 'manage_supplies';
    case ManagePublicApi = 'manage_public_api';
    case ManageLogo = 'manage_logo';
    case AccessHousekeepingBoard = 'access_housekeeping_board';
    case AccessInvoices = 'access_invoices';
    case ManageInvoices = 'manage_invoices';
}
