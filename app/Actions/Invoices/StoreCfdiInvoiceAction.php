<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Enums\CfdiInvoiceType;
use App\Enums\InvoiceStatus;
use App\Exceptions\InvalidCfdiException;
use App\Models\CfdiInvoice;
use App\Models\Reservation;
use App\Models\User;
use App\Services\CfdiXmlParserService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keeps an uploaded CFDI in the hotel's invoices: the XML text exactly as it came, plus the data the lists need.
 *
 * An income invoice can be attached to a reservation, which then becomes "invoiced" with the folio of the CFDI.
 */
class StoreCfdiInvoiceAction
{
    public function __construct(private CfdiXmlParserService $parser) {}

    /**
     * @throws ValidationException When the file is not a printable CFDI, it was loaded before, or the reservation cannot take it.
     */
    public function handle(User $user, string $xml, CfdiInvoiceType $type, ?int $reservationId = null, ?string $notes = null): CfdiInvoice
    {
        // The SAT issues UTF-8. Anything else could not be saved as text without altering it.
        if (! mb_check_encoding($xml, 'UTF-8')) {
            throw ValidationException::withMessages(['xml' => __('invoices.not_utf8')]);
        }

        try {
            $cfdi = $this->parser->parse($xml);
        } catch (InvalidCfdiException $exception) {
            throw ValidationException::withMessages(['xml' => $exception->getMessage()]);
        }

        $hotel = $user->hotel;
        // Case does not make an invoice different: `abc-…` and `ABC-…` are the same UUID.
        $uuid = mb_strtoupper((string) $cfdi['timbre']['uuid']);

        if (CfdiInvoice::query()->where('hotel_id', $hotel->id)->where('uuid', $uuid)->exists()) {
            throw ValidationException::withMessages(['xml' => __('invoices.duplicate')]);
        }

        try {
            return DB::transaction(function () use ($user, $xml, $type, $reservationId, $notes, $cfdi, $uuid): CfdiInvoice {
                $reservation = $this->reservationFor($type, $reservationId);

                $invoice = new CfdiInvoice([
                    'type' => $type,
                    'reservation_id' => $reservation?->id,
                    'uuid' => $uuid,
                    'serie' => $cfdi['serie'],
                    'folio' => $cfdi['folio'],
                    'emisor_rfc' => $cfdi['emisor']['rfc'],
                    'emisor_name' => $cfdi['emisor']['nombre'],
                    'receptor_rfc' => $cfdi['receptor']['rfc'],
                    'receptor_name' => $cfdi['receptor']['nombre'],
                    'subtotal' => $cfdi['sub_total'],
                    'total' => $cfdi['total'],
                    'currency' => $cfdi['moneda'],
                    // The CFDI date is the issuer's local time written without a zone.
                    'issued_at' => $cfdi['fecha'] === null ? null : CarbonImmutable::parse($cfdi['fecha'], $user->hotel->timezone)->utc(),
                    'notes' => $notes === null || trim($notes) === '' ? null : trim($notes),
                    'xml_content' => $xml,
                ]);
                $invoice->hotel_id = $user->hotel_id;
                $invoice->uploaded_by = $user->id;
                $invoice->save();

                if ($reservation !== null) {
                    $this->markAsInvoiced($reservation, $invoice);
                }

                return $invoice;
            });
        } catch (UniqueConstraintViolationException) {
            // Another request loaded the same invoice between the check and the save.
            throw ValidationException::withMessages(['xml' => __('invoices.duplicate')]);
        }
    }

    /**
     * The reservation an income invoice is attached to. The reservation must be of the hotel (the global scope sees to it).
     */
    private function reservationFor(CfdiInvoiceType $type, ?int $reservationId): ?Reservation
    {
        if ($reservationId === null) {
            return null;
        }

        if ($type !== CfdiInvoiceType::Income) {
            throw ValidationException::withMessages(['reservation_id' => __('invoices.reservation_only_income')]);
        }

        $reservation = Reservation::query()->lockForUpdate()->find($reservationId)
            ?? throw ValidationException::withMessages(['reservation_id' => __('invoices.reservation_not_found')]);

        if ($reservation->cfdiInvoice()->exists()) {
            throw ValidationException::withMessages(['reservation_id' => __('invoices.reservation_already_invoiced', ['code' => $reservation->code])]);
        }

        return $reservation;
    }

    private function markAsInvoiced(Reservation $reservation, CfdiInvoice $invoice): void
    {
        $reservation->requires_invoice = true;
        $reservation->invoice_status = InvoiceStatus::Invoiced;
        $reservation->invoice_folio = mb_substr((string) $invoice->reference(), 0, 60);
        $reservation->invoiced_at ??= now();
        $reservation->save();
    }
}
