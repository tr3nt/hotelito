<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\StaffPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StaffPayment
 */
class StaffPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'type_color' => $this->type->color(),
            'method' => $this->method->value,
            'method_label' => $this->method->label(),
            'method_icon' => $this->method->icon(),
            'method_color' => $this->method->color(),
            'amount' => (float) $this->amount,
            'paid_at' => $this->paid_at->toDateString(),
            'period_label' => $this->period_label,
            'notes' => $this->notes,
            'employee' => $this->whenLoaded('employee', fn () => [
                'id' => $this->employee->id,
                'full_name' => $this->employee->full_name,
                'position' => $this->employee->position,
            ]),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
        ];
    }
}
