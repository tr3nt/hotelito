<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Reservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Reservation
 */
class ReservationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'room_id' => $this->room_id,
            'guest_id' => $this->guest_id,
            'check_in_date' => $this->check_in_date->toDateString(),
            'check_out_date' => $this->check_out_date->toDateString(),
            'nights' => $this->nights,
            'adults' => $this->adults,
            'children' => $this->children,
            'nightly_rate' => (float) $this->nightly_rate,
            'lodging_amount' => (float) $this->lodging_amount,
            'extras_amount' => (float) $this->extras_amount,
            'total_amount' => (float) $this->total_amount,
            'paid_amount' => (float) $this->paid_amount,
            'balance_due' => $this->balance_due,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'allowed_transitions' => array_map(fn ($status) => $status->value, $this->status->allowedTransitions()),
            'is_editable' => $this->status->isEditable(),
            'source' => $this->source->value,
            'source_label' => $this->source->label(),
            'notes' => $this->notes,
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
            'checked_out_at' => $this->checked_out_at?->toIso8601String(),
            'charges' => $this->whenLoaded('charges', fn () => ReservationChargeResource::collection($this->charges)->resolve($request)),
            'payments' => $this->whenLoaded('payments', fn () => PaymentResource::collection($this->payments)->resolve($request)),
            'guest' => $this->whenLoaded('guest', fn () => [
                'id' => $this->guest->id,
                'full_name' => $this->guest->full_name,
                'phone' => $this->guest->phone,
                'email' => $this->guest->email,
                'is_vip' => $this->guest->is_vip,
                'rfc' => $this->guest->rfc,
                'business_name' => $this->guest->business_name,
                'fiscal_zip_code' => $this->guest->fiscal_zip_code,
                'tax_regime' => $this->guest->tax_regime,
                'cfdi_use' => $this->guest->cfdi_use,
            ]),
            'requires_invoice' => $this->requires_invoice,
            'invoice_status' => $this->invoice_status->value,
            'invoice_status_label' => $this->invoice_status->label(),
            'invoice_status_color' => $this->invoice_status->color(),
            'invoice_folio' => $this->invoice_folio,
            'invoiced_at' => $this->invoiced_at?->toIso8601String(),
            // The income CFDI attached to the reservation: its data only, never the XML.
            'cfdi_invoice' => $this->whenLoaded('cfdiInvoice', fn () => $this->cfdiInvoice === null ? null : [
                'id' => $this->cfdiInvoice->id,
                'uuid' => $this->cfdiInvoice->uuid,
                'uuid_short' => $this->cfdiInvoice->uuid === null ? null : substr($this->cfdiInvoice->uuid, 0, 8),
                'reference' => $this->cfdiInvoice->reference(),
                'receptor_rfc' => $this->cfdiInvoice->receptor_rfc,
                'receptor_name' => $this->cfdiInvoice->receptor_name,
                'total' => $this->cfdiInvoice->total === null ? null : (float) $this->cfdiInvoice->total,
                'currency' => $this->cfdiInvoice->currency,
            ]),
            'room' => $this->whenLoaded('room', fn () => [
                'id' => $this->room->id,
                'name' => $this->room->name,
                'floor' => $this->room->floor,
                // Physical state of the room, so the front desk knows whether it is ready for the guest.
                'status' => $this->room->status->value,
                'status_label' => $this->room->status->label(),
                'status_color' => $this->room->status->color(),
                'status_icon' => $this->room->status->icon(),
                'notes' => $this->room->notes,
                'room_type_name' => $this->room->relationLoaded('roomType') ? $this->room->roomType?->name : null,
            ]),
        ];
    }
}
