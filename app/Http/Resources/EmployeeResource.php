<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Employee
 */
class EmployeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'user_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'full_name' => $this->full_name,
            'position' => $this->position,
            'phone' => $this->phone,
            'pay_frequency' => $this->pay_frequency->value,
            'pay_frequency_label' => $this->pay_frequency->label(),
            'base_pay' => (float) $this->base_pay,
            'hired_at' => $this->hired_at?->toDateString(),
            'is_active' => $this->is_active,
            'notes' => $this->notes,
        ];
    }
}
