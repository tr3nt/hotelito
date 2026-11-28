<?php

declare(strict_types=1);

namespace App\Enums;

enum RoomStatus: string
{
    case Available = 'available';
    case Cleaning = 'cleaning';
    case Maintenance = 'maintenance';
    case OutOfService = 'out_of_service';

    /**
     * Human-readable status name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.room_status.'.$this->value);
    }

    /**
     * Vuetify theme color used to render the status.
     */
    public function color(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::Cleaning => 'warning',
            self::Maintenance => 'error',
            self::OutOfService => 'grey',
        };
    }

    /**
     * Material Design Icons name used to render the status.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Available => 'mdi-check-circle-outline',
            self::Cleaning => 'mdi-broom',
            self::Maintenance => 'mdi-wrench-outline',
            self::OutOfService => 'mdi-cancel',
        };
    }

    /**
     * Options for select inputs and status menus in the frontend.
     *
     * @return list<array{value: string, label: string, color: string, icon: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
                'color' => $status->color(),
                'icon' => $status->icon(),
            ],
            self::cases(),
        );
    }
}
