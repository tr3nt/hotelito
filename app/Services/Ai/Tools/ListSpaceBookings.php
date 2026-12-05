<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Enums\SpaceBookingStatus;
use App\Models\Hotel;
use App\Models\SpaceBooking;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Lists space bookings (events) for a hotel within a date range, with optional filtering by status and space.
 * Always filtered by hotel_id from the conversation (never trusting input). Returns up to 20 results ordered by
 * event_date and start_time ascending. Includes per-event: id, event_name, space name, event_date, start_time,
 * end_time, client_name, client_phone, guests_count, status, total_amount, paid_amount, balance_due.
 */
class ListSpaceBookings
{
    /**
     * Maximum number of results to return.
     */
    private const MAX_RESULTS = 20;

    /**
     * Execute the query and return the results.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function execute(Hotel $hotel, array $arguments): array
    {
        $data = $this->validate($arguments);

        $query = SpaceBooking::query()
            ->with(['space', 'payments'])
            ->where('hotel_id', $hotel->id)
            ->withSum('payments', 'amount');

        // Filter by date range
        if ($data['date_from'] !== null) {
            $query->whereDate('event_date', '>=', $data['date_from']);
        }

        if ($data['date_to'] !== null) {
            $query->whereDate('event_date', '<=', $data['date_to']);
        }

        // Filter by status if provided
        if ($data['status'] !== null) {
            $query->where('status', $data['status']);
        }

        // Filter by space_id if provided
        if ($data['space_id'] !== null) {
            $query->where('space_id', $data['space_id']);
        }

        // Order and limit
        $bookings = $query
            ->orderBy('event_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->limit(self::MAX_RESULTS)
            ->get();

        $totalCount = SpaceBooking::query()
            ->where('hotel_id', $hotel->id)
            ->when($data['date_from'] !== null, fn ($q) => $q->whereDate('event_date', '>=', $data['date_from']))
            ->when($data['date_to'] !== null, fn ($q) => $q->whereDate('event_date', '<=', $data['date_to']))
            ->when($data['status'] !== null, fn ($q) => $q->where('status', $data['status']))
            ->when($data['space_id'] !== null, fn ($q) => $q->where('space_id', $data['space_id']))
            ->count();

        // Format the response
        $events = $bookings->map(fn (SpaceBooking $booking): array => [
            'id' => $booking->id,
            'event_name' => $booking->event_name,
            'space_name' => $booking->space?->name ?? 'Sin especificar',
            'event_date' => $booking->event_date->format('d/m/Y'),
            'start_time' => substr((string) $booking->start_time, 0, 5),
            'end_time' => substr((string) $booking->end_time, 0, 5),
            'client_name' => $booking->client_name,
            'client_phone' => $booking->client_phone,
            'guests_count' => $booking->guests_count,
            'status' => $booking->status->label(),
            'total_amount' => round((float) $booking->total_amount, 2),
            'paid_amount' => $booking->paid_amount,
            'balance_due' => $booking->balance_due,
        ])->values()->all();

        if (empty($events)) {
            return [
                'ok' => true,
                'bookings' => [],
                'total_count' => 0,
                'currency' => $hotel->currency,
                'message' => 'No hay eventos registrados en el rango de fechas solicitado.',
            ];
        }

        return [
            'ok' => true,
            'bookings' => $events,
            'total_count' => $totalCount,
            'currency' => $hotel->currency,
        ];
    }

    /**
     * Validate arguments and return normalized data.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{date_from: Carbon|null, date_to: Carbon|null, status: SpaceBookingStatus|null, space_id: int|null}
     *
     * @throws ValidationException
     */
    private function validate(array $arguments): array
    {
        $today = Carbon::today();
        $defaultTo = $today->copy()->addDays(30);

        $dateFrom = $arguments['date_from'] ?? null;
        $dateTo = $arguments['date_to'] ?? null;
        $status = $arguments['status'] ?? null;
        $spaceId = $arguments['space_id'] ?? null;

        // Parse date_from, default to today
        if ($dateFrom !== null) {
            $dateFromParsed = $this->parseDate($dateFrom, 'date_from');
        } else {
            $dateFromParsed = $today;
        }

        // Parse date_to, default to +30 days
        if ($dateTo !== null) {
            $dateToParsed = $this->parseDate($dateTo, 'date_to');
        } else {
            $dateToParsed = $defaultTo;
        }

        // Validate that date_from is not after date_to
        if ($dateFromParsed->greaterThan($dateToParsed)) {
            throw ValidationException::withMessages([
                'date_from' => 'La fecha inicial no puede ser posterior a la fecha final.',
            ]);
        }

        // Validate status if provided
        $statusEnum = null;
        if ($status !== null) {
            $status = trim((string) $status);
            $statusEnum = SpaceBookingStatus::tryFrom($status);

            if ($statusEnum === null) {
                $validStatuses = implode(', ', array_column(SpaceBookingStatus::cases(), 'value'));
                throw ValidationException::withMessages([
                    'status' => "El estado debe ser uno de: {$validStatuses}.",
                ]);
            }
        }

        // Validate space_id if provided
        $spaceIdInt = null;
        if ($spaceId !== null) {
            if (! is_int($spaceId) && ! is_string($spaceId)) {
                throw ValidationException::withMessages(['space_id' => 'El ID del espacio debe ser un número.']);
            }

            $spaceIdInt = (int) $spaceId;

            if ($spaceIdInt <= 0) {
                throw ValidationException::withMessages(['space_id' => 'El ID del espacio debe ser mayor a cero.']);
            }
        }

        return [
            'date_from' => $dateFromParsed,
            'date_to' => $dateToParsed,
            'status' => $statusEnum,
            'space_id' => $spaceIdInt,
        ];
    }

    /**
     * Parse and validate a date string in YYYY-MM-DD format.
     *
     * @throws ValidationException
     */
    private function parseDate(mixed $dateString, string $field): Carbon
    {
        if (! is_string($dateString)) {
            throw ValidationException::withMessages([
                $field => 'La fecha debe ser una cadena de texto en formato AAAA-MM-DD.',
            ]);
        }

        $dateString = trim($dateString);

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $dateString, 'UTC');

            if ($parsed === false) {
                throw new \Exception('Invalid date');
            }

            return $parsed;
        } catch (\Exception) {
            throw ValidationException::withMessages([
                $field => 'La fecha debe estar en formato AAAA-MM-DD.',
            ]);
        }
    }
}
