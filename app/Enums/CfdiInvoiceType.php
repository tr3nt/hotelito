<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Which way a stored CFDI goes: issued by the hotel to a client, or received from a supplier.
 */
enum CfdiInvoiceType: string
{
    case Income = 'income';
    case Expense = 'expense';

    /**
     * Human-readable name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.cfdi_invoice_type.'.$this->value);
    }
}
