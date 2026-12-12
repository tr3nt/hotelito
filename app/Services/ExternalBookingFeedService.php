<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\BookingSource;
use App\Models\Reservation;
use App\Models\SpaceBooking;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The reservations and event requests of a hotel that arrived on their own (from its website or from Telegram) after a
 * moment, so the panel can warn the front desk. Only the few columns a notice needs are read.
 *
 * The moment the next question starts from (`server_time`) is the server's clock, never the browser's, and it is kept
 * one second behind: times are stored without fractions, so a booking made in the same second as a check could
 * otherwise slip between two checks. A booking told twice is harmless, because the browser remembers what it showed.
 */
class ExternalBookingFeedService
{
    /** Most notices answered at once. */
    public const LIMIT = 10;

    /**
     * Where a browser starts listening: nothing from the past, only what arrives from now on.
     */
    public function startingPoint(): CarbonImmutable
    {
        return CarbonImmutable::now()->startOfSecond()->subSecond();
    }

    /**
     * @return array{server_time: string, items: list<array<string, mixed>>}
     */
    public function since(int $hotelId, CarbonImmutable $since): array
    {
        // Created times are saved in the application's time zone.
        $after = $since->setTimezone((string) config('app.timezone'));

        $items = $this->reservations($hotelId, $after)
            ->concat($this->events($hotelId, $after))
            ->sortBy([['created_at', 'asc'], ['type', 'asc'], ['id', 'asc']])
            ->values();

        $hasMore = $items->count() > self::LIMIT;
        $page = $items->take(self::LIMIT)->values();

        // With more waiting, the next check continues right after the last notice; otherwise it starts from now.
        $next = $hasMore ? CarbonImmutable::parse($page->last()['created_at']) : $this->startingPoint();

        return [
            'server_time' => $next->utc()->format('Y-m-d\TH:i:s\Z'),
            'items' => $page->map(fn (array $item): array => array_diff_key($item, ['created_at' => true]))->all(),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function reservations(int $hotelId, CarbonImmutable $after)
    {
        return Reservation::query()
            ->where('hotel_id', $hotelId)
            ->whereIn('origin', BookingSource::externalValues())
            ->where('created_at', '>', $after)
            ->with('guest:id,first_name,last_name')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(self::LIMIT + 1)
            ->get(['id', 'hotel_id', 'guest_id', 'code', 'check_in_date', 'check_out_date', 'origin', 'created_at'])
            ->map(fn (Reservation $reservation): array => [
                'type' => 'reservation',
                'id' => $reservation->id,
                'source' => $reservation->origin->value,
                'source_label' => $reservation->origin->inlineLabel(),
                'title' => trim($reservation->code.' · '.($reservation->guest?->full_name ?? '')),
                'date_summary' => $reservation->check_in_date->format('d/m/Y').' al '.$reservation->check_out_date->format('d/m/Y'),
                'url' => route('app.reservations.index', absolute: false),
                'created_at' => $reservation->created_at->toIso8601String(),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function events(int $hotelId, CarbonImmutable $after)
    {
        return SpaceBooking::query()
            ->where('hotel_id', $hotelId)
            ->whereIn('origin', BookingSource::externalValues())
            ->where('created_at', '>', $after)
            ->with('space:id,name')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(self::LIMIT + 1)
            ->get(['id', 'hotel_id', 'space_id', 'event_name', 'event_date', 'start_time', 'end_time', 'origin', 'created_at'])
            ->map(fn (SpaceBooking $booking): array => [
                'type' => 'space_booking',
                'id' => $booking->id,
                'source' => $booking->origin->value,
                'source_label' => $booking->origin->inlineLabel(),
                'title' => trim($booking->event_name.' · '.($booking->space?->name ?? '')),
                'date_summary' => $booking->event_date->format('d/m/Y').', '.substr((string) $booking->start_time, 0, 5).'–'.substr((string) $booking->end_time, 0, 5),
                'url' => route('app.space-bookings.index', absolute: false),
                'created_at' => $booking->created_at->toIso8601String(),
            ]);
    }
}
