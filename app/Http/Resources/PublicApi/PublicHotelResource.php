<?php

declare(strict_types=1);

namespace App\Http\Resources\PublicApi;

use App\Models\Hotel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a hotel's website may know about the hotel. Never keys, users or internal settings.
 *
 * @mixin Hotel
 */
class PublicHotelResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'city' => $this->city,
            'state' => $this->state,
            'phone' => $this->phone,
            'email' => $this->email,
            'check_in_time' => substr((string) $this->check_in_time, 0, 5),
            'check_out_time' => substr((string) $this->check_out_time, 0, 5),
            'currency' => $this->currency,
            'has_spaces' => $this->spaces()->where('is_active', true)->exists(),
        ];
    }
}
