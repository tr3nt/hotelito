<?php

declare(strict_types=1);

namespace App\Actions\Spaces;

use Carbon\CarbonImmutable;

/**
 * Times of an event are saved as `H:i:s`, so they compare the same way in every database.
 */
final class SpaceBookingTimes
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        foreach (['start_time', 'end_time'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = CarbonImmutable::parse('2000-01-01 '.$data[$key])->format('H:i:s');
            }
        }

        if (isset($data['event_date'])) {
            $data['event_date'] = CarbonImmutable::parse($data['event_date'])->toDateString();
        }

        return $data;
    }
}
