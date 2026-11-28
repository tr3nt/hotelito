<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Hotel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Hotel as the platform superadmin sees it.
 *
 * @mixin Hotel
 */
class AdminHotelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'city' => $this->city,
            'state' => $this->state,
            'phone' => $this->phone,
            'email' => $this->email,
            'plan' => $this->plan->value,
            'plan_label' => $this->plan->label(),
            'plan_color' => $this->plan->color(),
            'plan_price' => $this->plan->monthlyPrice(),
            'room_limit' => $this->plan->roomLimit(),
            'subscription_ends_at' => $this->subscription_ends_at?->toDateString(),
            'days_until_renewal' => $this->daysUntilRenewal(),
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'rooms_count' => $this->whenCounted('rooms'),
            'users_count' => $this->whenCounted('users'),
            'reservations_count' => $this->whenCounted('reservations'),
            'owner' => $this->whenLoaded('owner', fn () => $this->owner === null ? null : [
                'name' => $this->owner->name,
                'email' => $this->owner->email,
            ]),
        ];
    }
}
