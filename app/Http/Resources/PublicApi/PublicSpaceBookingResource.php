<?php

declare(strict_types=1);

namespace App\Http\Resources\PublicApi;

use App\Models\SpaceBooking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The receipt of an event request made from the website.
 *
 * @mixin SpaceBooking
 */
class PublicSpaceBookingResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'space_name' => $this->space->name,
            'event_name' => $this->event_name,
            'event_date' => $this->event_date->toDateString(),
            'start_time' => substr((string) $this->start_time, 0, 5),
            'end_time' => substr((string) $this->end_time, 0, 5),
            'estimated_total' => (float) $this->total_amount,
            'status' => $this->status->value,
            'status_label' => __('public-api.space_booking_status_label'),
            'message' => __('public-api.space_booking_received'),
        ];
    }
}
