<?php

declare(strict_types=1);

namespace App\Enums;

enum ReservationStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case CheckedOut = 'checked_out';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    /**
     * Human-readable status name for the user interface (es-MX).
     */
    public function label(): string
    {
        return __('enums.reservation_status.'.$this->value);
    }

    /**
     * Vuetify theme color used to render the status.
     */
    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Confirmed => 'info',
            self::CheckedIn => 'success',
            self::CheckedOut => 'grey',
            self::Cancelled, self::NoShow => 'error',
        };
    }

    /**
     * Whether a reservation in this status holds its room for the booked dates.
     */
    public function blocksAvailability(): bool
    {
        return match ($this) {
            self::Pending, self::Confirmed, self::CheckedIn => true,
            self::CheckedOut, self::Cancelled, self::NoShow => false,
        };
    }

    /**
     * Statuses a reservation can move to from this one. Closed reservations have none.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Cancelled, self::NoShow],
            self::Confirmed => [self::CheckedIn, self::Cancelled, self::NoShow],
            self::CheckedIn => [self::CheckedOut],
            self::CheckedOut, self::Cancelled, self::NoShow => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, $this->allowedTransitions(), true);
    }

    /**
     * Statuses that can still be edited: the reservation is alive and holds its room.
     */
    public function isEditable(): bool
    {
        return $this->blocksAvailability();
    }

    /**
     * Statuses that blocked the room at some point and belong on the calendar.
     *
     * @return list<self>
     */
    public static function calendarStatuses(): array
    {
        return [self::Pending, self::Confirmed, self::CheckedIn, self::CheckedOut];
    }

    /**
     * @return list<self>
     */
    public static function blockingStatuses(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status): bool => $status->blocksAvailability()));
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
