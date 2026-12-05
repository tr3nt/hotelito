<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\Permission;
use App\Models\Supply;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Supply as the cleaning board shows it. The sale price is only for who manages supplies:
 * housekeeping and reception never see prices.
 *
 * @mixin Supply
 */
class SupplyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'category_icon' => $this->category->icon(),
            'category_color' => $this->category->color(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'sale_price' => $this->when(
                $request->user()?->can(Permission::ManageSupplies->value) === true,
                fn () => $this->sale_price === null ? null : (float) $this->sale_price,
            ),
            'notes' => $this->notes,
            'purchase_quantity' => $this->purchase_quantity,
            'is_active' => $this->is_active,
            'updated_by' => $this->whenLoaded('updatedBy', fn () => $this->updatedBy?->name),
            'status_updated_at' => $this->status_updated_at?->toIso8601String(),
        ];
    }
}
