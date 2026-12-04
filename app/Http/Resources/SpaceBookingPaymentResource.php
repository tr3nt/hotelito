<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\SpaceBookingPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SpaceBookingPayment
 */
class SpaceBookingPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'method' => $this->method->value,
            'method_label' => $this->method->label(),
            'amount' => (float) $this->amount,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'notes' => $this->notes,
            'received_by' => $this->whenLoaded('receiver', fn () => $this->receiver?->name),
        ];
    }
}
