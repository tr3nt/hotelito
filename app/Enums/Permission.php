<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Abilities that only some roles have. Everything not listed here (viewing the calendar, handling
 * reservations, changing room status, creating and editing guests, recording payments and viewing
 * the cash register) is available to every role.
 *
 * Each case is also a Laravel gate, so it works with `can:` middleware, `$user->can()` and `auth.can` in Vue.
 */
enum Permission: string
{
    case ManageTeam = 'manage_team';
    case ManageRooms = 'manage_rooms';
    case DeleteGuests = 'delete_guests';
    case RefundPayments = 'refund_payments';
    case DeletePayments = 'delete_payments';
    case ManageSettings = 'manage_settings';
    case ManageStaff = 'manage_staff';
}
