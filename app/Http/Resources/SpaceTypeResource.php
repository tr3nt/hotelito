<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\SpaceType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SpaceType
 */
class SpaceTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'spaces_count' => $this->whenCounted('spaces'),
        ];
    }
}
