<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Validation\Rules\Unique;

class UpdateRoomRequest extends StoreRoomRequest
{
    /**
     * Same as on creation, but the room being edited may keep its own name.
     */
    protected function uniqueNameRule(): Unique
    {
        return parent::uniqueNameRule()->ignore($this->route('room'));
    }
}
