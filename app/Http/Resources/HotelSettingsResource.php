<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Hotel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Only the editable settings: no id, slug or active flag.
 *
 * @mixin Hotel
 */
class HotelSettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'address' => $this->address,
            'city' => $this->city,
            'state' => $this->state,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsapp,
            'email' => $this->email,
            'timezone' => $this->timezone,
            'check_in_time' => $this->check_in_time,
            'check_out_time' => $this->check_out_time,
            'default_deposit_percent' => $this->default_deposit_percent,
            'cancellation_policy' => $this->cancellation_policy,
            'house_rules' => $this->house_rules,
        ];
    }
}
