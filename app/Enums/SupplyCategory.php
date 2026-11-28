<?php

declare(strict_types=1);

namespace App\Enums;

enum SupplyCategory: string
{
    case Bathroom = 'bathroom';
    case Cleaning = 'cleaning';
    case Linens = 'linens';
    case Amenities = 'amenities';
    case Minibar = 'minibar';
    case Other = 'other';

    /**
     * Human-readable category name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.supply_category.'.$this->value);
    }

    /**
     * Material Design Icons name used to render the category.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Bathroom => 'mdi-shower',
            self::Cleaning => 'mdi-spray-bottle',
            self::Linens => 'mdi-bed-outline',
            self::Amenities => 'mdi-coffee-outline',
            self::Minibar => 'mdi-fridge-outline',
            self::Other => 'mdi-package-variant-closed',
        };
    }

    /**
     * Vuetify theme color used to render the category.
     */
    public function color(): string
    {
        return match ($this) {
            self::Bathroom => 'info',
            self::Cleaning => 'secondary',
            self::Linens => 'primary',
            self::Amenities => 'accent',
            self::Minibar => 'warning',
            self::Other => 'grey',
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
