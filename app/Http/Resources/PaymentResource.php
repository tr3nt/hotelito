<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reservation_id' => $this->reservation_id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'type_color' => $this->type->color(),
            'method' => $this->method->value,
            'method_label' => $this->method->label(),
            'method_icon' => $this->method->icon(),
            'method_color' => $this->method->color(),
            'amount' => (float) $this->amount,
            'reference' => $this->reference,
            'paid_at' => $this->paid_at->toIso8601String(),
            'notes' => $this->notes,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
            'reservation' => $this->whenLoaded('reservation', fn () => [
                'id' => $this->reservation->id,
                'code' => $this->reservation->code,
                'guest_name' => $this->reservation->relationLoaded('guest') ? $this->reservation->guest?->full_name : null,
            ]),
        ];
    }
}
