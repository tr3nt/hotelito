<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The structured reports of the hotel the AI assistant can send by email. Each one has a fixed content
 * built from the hotel's real data, so the assistant can never send free text through it.
 */
enum HotelReportType: string
{
    case LowSupplies = 'low_supplies';
    case TodaySummary = 'today_summary';
    case RoomsStatus = 'rooms_status';
    case MonthlyBalance = 'monthly_balance';

    /**
     * Human-readable report name for the user interface and the email (es-MX).
     */
    public function label(): string
    {
        return __('enums.hotel_report_type.'.$this->value);
    }

    /**
     * Every permission the person asking for the report needs, the same ones as the page that shows that data.
     *
     * @return list<Permission>
     */
    public function requiredPermissions(): array
    {
        return match ($this) {
            self::LowSupplies, self::TodaySummary, self::RoomsStatus => [Permission::AccessFrontDesk],
            self::MonthlyBalance => [Permission::AccessFrontDesk, Permission::ManageExpenses],
        };
    }
}
