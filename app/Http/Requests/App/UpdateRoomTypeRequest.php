<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Validation\Rules\Unique;

class UpdateRoomTypeRequest extends StoreRoomTypeRequest
{
    /**
     * Same as on creation, but the room type being edited may keep its own name.
     */
    protected function uniqueNameRule(): Unique
    {
        return parent::uniqueNameRule()->ignore($this->route('roomType'));
    }
}
