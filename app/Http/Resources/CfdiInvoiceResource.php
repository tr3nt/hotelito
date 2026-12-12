<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\CfdiInvoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a list or a reservation shows about a stored CFDI. Never the XML.
 *
 * @mixin CfdiInvoice
 */
class CfdiInvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'uuid' => $this->uuid,
            'uuid_short' => $this->uuid === null ? null : substr($this->uuid, 0, 8),
            'serie' => $this->serie,
            'folio' => $this->folio,
            'reference' => $this->reference(),
            'emisor_rfc' => $this->emisor_rfc,
            'emisor_name' => $this->emisor_name,
            'receptor_rfc' => $this->receptor_rfc,
            'receptor_name' => $this->receptor_name,
            'counterparty_name' => $this->counterparty()['name'],
            'counterparty_rfc' => $this->counterparty()['rfc'],
            'subtotal' => $this->subtotal === null ? null : (float) $this->subtotal,
            'total' => $this->total === null ? null : (float) $this->total,
            'currency' => $this->currency,
            'issued_at' => $this->issued_at?->toIso8601String(),
            'notes' => $this->notes,
            'reservation_id' => $this->reservation_id,
            'reservation_code' => $this->whenLoaded('reservation', fn () => $this->reservation?->code),
        ];
    }
}
