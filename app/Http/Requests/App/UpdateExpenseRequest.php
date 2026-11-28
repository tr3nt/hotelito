<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

/**
 * Same rules as recording one: the route's `{expense}` only resolves inside the user's hotel.
 */
class UpdateExpenseRequest extends StoreExpenseRequest {}
