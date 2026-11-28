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
}
