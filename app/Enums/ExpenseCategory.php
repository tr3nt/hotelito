<?php

declare(strict_types=1);

namespace App\Enums;

enum ExpenseCategory: string
{
    case Utilities = 'utilities';
    case Supplies = 'supplies';
    case Maintenance = 'maintenance';
    case Laundry = 'laundry';
    case Rent = 'rent';
    case TaxesPermits = 'taxes_permits';
    case Other = 'other';

    /**
     * Human-readable category name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.expense_category.'.$this->value);
    }

    /**
     * Material Design Icons name used to render the category.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Utilities => 'mdi-lightning-bolt-outline',
            self::Supplies => 'mdi-spray-bottle',
            self::Maintenance => 'mdi-wrench-outline',
            self::Laundry => 'mdi-washing-machine',
            self::Rent => 'mdi-home-city-outline',
            self::TaxesPermits => 'mdi-file-document-outline',
            self::Other => 'mdi-dots-horizontal-circle-outline',
        };
    }

    /**
     * Vuetify theme color used to render the category.
     */
    public function color(): string
    {
        return match ($this) {
            self::Utilities => 'info',
            self::Supplies => 'secondary',
            self::Maintenance => 'warning',
            self::Laundry => 'primary',
            self::Rent => 'error',
            self::TaxesPermits, self::Other => 'grey',
        };
    }

    /**
     * Options for select inputs and chips in the frontend.
     *
     * @return list<array{value: string, label: string, icon: string, color: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $category): array => [
                'value' => $category->value,
                'label' => $category->label(),
                'icon' => $category->icon(),
                'color' => $category->color(),
            ],
            self::cases(),
        );
    }
}
