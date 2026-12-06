<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\SpaceBooking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lightweight serialization of space bookings for the calendar view: only the fields
 * needed to display events on the timeline, without payment history or related models.
 *
 * @mixin SpaceBooking
 */
class SpaceBookingCalendarResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'space_id' => $this->space_id,
            'event_name' => $this->event_name,
            'client_name' => $this->client_name,
            'event_date' => $this->event_date->toDateString(),
            'start_time' => substr($this->start_time, 0, 5),
            'end_time' => substr($this->end_time, 0, 5),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'total_amount' => (float) $this->total_amount,
            'paid_amount' => $this->paid_amount,
            'balance_due' => $this->balance_due,
        ];
    }
}
