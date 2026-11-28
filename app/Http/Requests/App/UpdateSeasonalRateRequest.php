<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

/**
 * Same rules as creating one: the route's `{seasonalRate}` only resolves inside the user's hotel.
 */
class UpdateSeasonalRateRequest extends StoreSeasonalRateRequest {}
