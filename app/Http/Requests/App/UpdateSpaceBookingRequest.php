<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

/**
 * Same fields and rules as on creation: the whole form is sent again when an event is edited.
 */
class UpdateSpaceBookingRequest extends StoreSpaceBookingRequest {}
