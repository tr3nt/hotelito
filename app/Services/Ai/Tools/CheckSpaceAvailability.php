<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Enums\SpaceBookingStatus;
use App\Enums\SpacePricingType;
use App\Models\Hotel;
use App\Models\Space;
use App\Models\SpaceBooking;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Checks space availability for given dates and times, with optional filtering by guest count.
 * Always filtered by hotel_id from the conversation (never trusting input).
 * Returns up to 20 results ordered by space name.
 *
 * Without event_date/start_time/end_time: returns catalog of active spaces with name, type, capacity, pricing_type, base_price, description.
 * With dates/times: returns spaces marked as available (true/false) with estimated_price calculated per pricing_type.
 * Strict privacy: never exposes client_name, event_name, paid_amount, or balance_due from bookings.
 * In Guest Mode, only says "unavailable" without reason.
 */
class CheckSpaceAvailability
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
    public function execute(Hotel $hotel, array $arguments, bool $isGuestMode = false): array
    {
        $data = $this->validate($arguments);

        // Start with all active spaces for this hotel
        $query = Space::query()
            ->where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->with('spaceType');

        // Filter by capacity if guests_count is provided
        if ($data['guests_count'] !== null) {
            $query->where('capacity', '>=', $data['guests_count']);
        }

        $spaces = $query
            ->orderBy('name', 'asc')
            ->limit(self::MAX_RESULTS)
            ->get();

        // If no dates/times provided: return catalog only
        if ($data['event_date'] === null) {
            return [
                'ok' => true,
                'mode' => 'catalog',
                'currency' => $hotel->currency,
                'spaces' => $spaces->map(fn (Space $space): array => [
                    'id' => $space->id,
                    'name' => $space->name,
                    'space_type' => $space->spaceType?->name ?? 'Sin especificar',
                    'capacity' => $space->capacity,
                    'pricing_type' => $space->pricing_type->value,
                    'pricing_type_label' => $space->pricing_type->label(),
                    'base_price' => round((float) $space->base_price, 2),
                    'description' => $space->description,
                ])->values()->all(),
                ...($spaces->isEmpty() ? ['message' => 'No hay espacios disponibles en el catálogo.'] : []),
            ];
        }

        // With dates/times: check availability for each space
        $eventDate = $data['event_date'];
        $startTime = $data['start_time'];
        $endTime = $data['end_time'];

        // Calculate hours for per_hour pricing
        $start = CarbonImmutable::parse('2000-01-01 '.$startTime);
        $end = CarbonImmutable::parse('2000-01-01 '.$endTime);
        $hours = max(0, $start->diffInMinutes($end, false)) / 60;

        $result = $spaces->map(function (Space $space) use ($hotel, $eventDate, $startTime, $endTime, $hours): array {
            $available = $this->isSpaceAvailable($hotel, $space, $eventDate, $startTime, $endTime);
            $estimatedPrice = $this->calculateEstimatedPrice($space, $hours);

            return [
                'id' => $space->id,
                'name' => $space->name,
                'space_type' => $space->spaceType?->name ?? 'Sin especificar',
                'capacity' => $space->capacity,
                'pricing_type' => $space->pricing_type->value,
                'pricing_type_label' => $space->pricing_type->label(),
                'base_price' => round((float) $space->base_price, 2),
                'description' => $space->description,
                'available' => $available,
                'estimated_price' => $estimatedPrice,
            ];
        })->values()->all();

        return [
            'ok' => true,
            'mode' => 'availability',
            'event_date' => $eventDate->format('d/m/Y'),
            'start_time' => $startTime,
            'end_time' => $endTime,
            'currency' => $hotel->currency,
            'spaces' => $result,
            ...($result === [] ? ['message' => 'No hay espacios disponibles para el rango de fechas y horarios solicitados.'] : []),
        ];
    }

    /**
     * Check if a space is available on the given date and time range.
     * Uses the same overlap logic as SpaceBooking: status != cancelled AND existing.start < new.end AND existing.end > new.start
     */
    private function isSpaceAvailable(Hotel $hotel, Space $space, Carbon $eventDate, string $startTime, string $endTime): bool
    {
        $conflict = SpaceBooking::query()
            ->where('hotel_id', $hotel->id)
            ->where('space_id', $space->id)
            ->whereDate('event_date', '=', $eventDate->toDateString())
            ->where('status', '!=', SpaceBookingStatus::Cancelled)
            // Check time overlap: existing.start_time < new.end_time AND existing.end_time > new.start_time
            ->whereRaw('start_time < ?', [$endTime])
            ->whereRaw('end_time > ?', [$startTime])
            ->exists();

        return ! $conflict;
    }

    /**
     * Calculate estimated price based on space pricing_type and hours.
     */
    private function calculateEstimatedPrice(Space $space, float $hours): float
    {
        return match ($space->pricing_type) {
            SpacePricingType::PerHour => round((float) $space->base_price * $hours, 2),
            SpacePricingType::PerEvent, SpacePricingType::PerDay => round((float) $space->base_price, 2),
        };
    }

    /**
     * Validate arguments and return normalized data.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{event_date: Carbon|null, start_time: string|null, end_time: string|null, guests_count: int|null}
     *
     * @throws ValidationException
     */
    private function validate(array $arguments): array
    {
        $eventDate = $arguments['event_date'] ?? null;
        $startTime = $arguments['start_time'] ?? null;
        $endTime = $arguments['end_time'] ?? null;
        $guestsCount = $arguments['guests_count'] ?? null;

        // Parse event_date if provided
        $eventDateParsed = null;
        if ($eventDate !== null) {
            $eventDateParsed = $this->parseDate($eventDate, 'event_date');
        }

        // Parse and validate start_time if provided
        if ($startTime !== null) {
            $startTime = trim((string) $startTime);
            if (! preg_match('/^\d{1,2}:\d{2}$/', $startTime)) {
                throw ValidationException::withMessages([
                    'start_time' => 'La hora de inicio debe estar en formato HH:MM.',
                ]);
            }
        }

        // Parse and validate end_time if provided
        if ($endTime !== null) {
            $endTime = trim((string) $endTime);
            if (! preg_match('/^\d{1,2}:\d{2}$/', $endTime)) {
                throw ValidationException::withMessages([
                    'end_time' => 'La hora de fin debe estar en formato HH:MM.',
                ]);
            }
        }

        // If start_time and end_time are both provided, validate end_time > start_time
        if ($startTime !== null && $endTime !== null) {
            $start = CarbonImmutable::parse('2000-01-01 '.$startTime);
            $end = CarbonImmutable::parse('2000-01-01 '.$endTime);

            if (! $end->greaterThan($start)) {
                throw ValidationException::withMessages([
                    'end_time' => 'La hora de fin debe ser posterior a la hora de inicio.',
                ]);
            }
        }

        // Validate guests_count if provided
        $guestsCountInt = null;
        if ($guestsCount !== null) {
            if (! is_int($guestsCount) && ! is_string($guestsCount)) {
                throw ValidationException::withMessages(['guests_count' => 'La cantidad de huéspedes debe ser un número.']);
            }

            $guestsCountInt = (int) $guestsCount;

            if ($guestsCountInt <= 0) {
                throw ValidationException::withMessages(['guests_count' => 'La cantidad de huéspedes debe ser mayor a cero.']);
            }
        }

        // If event_date is provided, start_time and end_time are also required
        if ($eventDateParsed !== null && ($startTime === null || $endTime === null)) {
            throw ValidationException::withMessages([
                'start_time' => 'Si proporciona event_date, también debe incluir start_time y end_time.',
                'end_time' => 'Si proporciona event_date, también debe incluir start_time y end_time.',
            ]);
        }

        return [
            'event_date' => $eventDateParsed,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'guests_count' => $guestsCountInt,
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
