<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Support\Arr;

/**
 * Editing a hotel uses the same rules as creating it, without the owner's account.
 */
class UpdateHotelRequest extends StoreHotelRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return Arr::except(parent::rules(), ['owner_name', 'owner_email', 'owner_password']);
    }
}
