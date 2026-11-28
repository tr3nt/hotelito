<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

trait ParsesDateRange
{
    /**
     * Range from the `date_from` and `date_to` query parameters, in order. Missing or invalid
     * dates fall back to the defaults.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    protected function dateRange(Request $request, CarbonImmutable $defaultFrom, CarbonImmutable $defaultTo): array
    {
        $from = $this->parseDate($request->query('date_from')) ?? $defaultFrom;
        $to = $this->parseDate($request->query('date_to')) ?? $defaultTo;

        return $to->lessThan($from) ? [$to, $from] : [$from, $to];
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (is_string($value) && CarbonImmutable::canBeCreatedFromFormat($value, 'Y-m-d')) {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value);
        }

        return null;
    }
}
