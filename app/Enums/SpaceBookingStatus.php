<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The life of an event booking: pending → confirmed → completed, or cancelled while it has not happened.
 */
enum SpaceBookingStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * Human-readable status name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.space_booking_status.'.$this->value);
    }

    /**
     * Vuetify theme color used to render the status.
     */
    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Confirmed => 'info',
            self::Completed => 'surface',
            self::Cancelled => 'error',
        };
    }

    /**
     * Material Design Icons name used to render the status (so it is never shown by color alone).
     */
    public function icon(): string
    {
        return match ($this) {
            self::Pending => 'mdi-clock-outline',
            self::Confirmed => 'mdi-check-circle-outline',
            self::Completed => 'mdi-flag-checkered',
            self::Cancelled => 'mdi-close-circle-outline',
        };
    }

    /**
     * The statuses an event can move to from this one.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Completed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, $this->allowedTransitions(), true);
    }

    /**
     * Whether the booking holds the space (every status except cancelled), so nothing else can be booked over it.
     */
    public function holdsSpace(): bool
    {
        return $this !== self::Cancelled;
    }

    /**
     * Whether the details of the event can still be edited.
     */
    public function isEditable(): bool
    {
        return $this === self::Pending || $this === self::Confirmed;
    }

    /**
     * Options for select inputs and chips in the frontend.
     *
     * @return list<array{value: string, label: string, color: string, icon: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $status): array => ['value' => $status->value, 'label' => $status->label(), 'color' => $status->color(), 'icon' => $status->icon()],
            self::cases(),
        );
    }
}
