<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoiceStatus: string
{
    case NotRequired = 'not_required';
    case Pending = 'pending';
    case Invoiced = 'invoiced';

    /**
     * Human-readable status name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.invoice_status.'.$this->value);
    }

    /**
     * Vuetify theme color used to render the status.
     */
    public function color(): string
    {
        return match ($this) {
            self::NotRequired => 'info',
            self::Pending => 'warning',
            self::Invoiced => 'success',
        };
    }

    /**
     * Options for select inputs and chips in the frontend.
     *
     * @return list<array{value: string, label: string, color: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
                'color' => $status->color(),
            ],
            self::cases(),
        );
    }
}
