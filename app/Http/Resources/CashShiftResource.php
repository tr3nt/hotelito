<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CashShiftResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'opened_at' => $this->opened_at->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'opened_by' => $this->openedByUser->name,
            'closed_by' => $this->closedByUser?->name,
            'opening_cash' => $this->opening_cash,
            'expected_cash' => $this->expected_cash,
            'counted_cash' => $this->counted_cash,
            'cash_difference' => $this->cash_difference,
            'expected_card' => $this->expected_card,
            'expected_transfer' => $this->expected_transfer,
            'notes' => $this->notes,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
        ];
    }
}
