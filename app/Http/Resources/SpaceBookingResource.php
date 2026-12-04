<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\SpaceBooking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SpaceBooking
 */
class SpaceBookingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'space_id' => $this->space_id,
            'space_name' => $this->whenLoaded('space', fn () => $this->space->name),
            'guest_id' => $this->guest_id,
            'guest_name' => $this->whenLoaded('guest', fn () => $this->guest?->full_name),
            'client_name' => $this->client_name,
            'client_phone' => $this->client_phone,
            'client_email' => $this->client_email,
            'event_name' => $this->event_name,
            'event_date' => $this->event_date->toDateString(),
            'start_time' => substr($this->start_time, 0, 5),
            'end_time' => substr($this->end_time, 0, 5),
            'guests_count' => $this->guests_count,
            'total_amount' => (float) $this->total_amount,
            'paid_amount' => $this->paid_amount,
            'balance_due' => $this->balance_due,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'status_icon' => $this->status->icon(),
            'allowed_transitions' => array_map(fn ($status): string => $status->value, $this->status->allowedTransitions()),
            'is_editable' => $this->status->isEditable(),
            'can_receive_payments' => $this->status->holdsSpace() && $this->balance_due > 0,
            'notes' => $this->notes,
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            // Plain arrays, so the page receives a list and not a wrapped collection.
            'payments' => $this->whenLoaded('payments', fn (): array => $this->payments
                ->map(fn ($payment): array => (new SpaceBookingPaymentResource($payment))->resolve($request))
                ->all()),
        ];
    }
}
