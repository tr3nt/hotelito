<?php

declare(strict_types=1);

namespace App\Http\Resources\PublicApi;

use App\Models\Reservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The receipt of a reservation request made from the website.
 *
 * @mixin Reservation
 */
class PublicReservationResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'status' => $this->status->value,
            'status_label' => __('public-api.reservation_status_label'),
            'check_in' => $this->check_in_date->toDateString(),
            'check_out' => $this->check_out_date->toDateString(),
            'nights' => $this->nights,
            'total_amount' => (float) $this->total_amount,
            'message' => __('public-api.reservation_received'),
        ];
    }
}
