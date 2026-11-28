<?php

declare(strict_types=1);

namespace App\Enums;

enum ChargeCategory: string
{
    case RoomService = 'room_service';
    case Bar = 'bar';
    case Laundry = 'laundry';
    case Spa = 'spa';
    case LateCheckout = 'late_checkout';
    case ExtraGuest = 'extra_guest';
    case Other = 'other';

    /**
     * Human-readable category name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.charge_category.'.$this->value);
    }

    /**
     * Material Design Icons name used to render the category.
     */
    public function icon(): string
    {
        return match ($this) {
            self::RoomService => 'mdi-room-service-outline',
            self::Bar => 'mdi-glass-cocktail',
            self::Laundry => 'mdi-washing-machine',
            self::Spa => 'mdi-spa-outline',
            self::LateCheckout => 'mdi-clock-outline',
            self::ExtraGuest => 'mdi-account-plus-outline',
            self::Other => 'mdi-receipt-text-outline',
        };
    }

    /**
     * Vuetify theme color used to render the category.
     */
    public function color(): string
    {
        return match ($this) {
            self::RoomService => 'primary',
            self::Bar => 'accent',
            self::Laundry, self::ExtraGuest => 'info',
            self::Spa => 'secondary',
            self::LateCheckout => 'warning',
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
