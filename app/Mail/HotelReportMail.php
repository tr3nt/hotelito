<?php

declare(strict_types=1);

namespace App\Mail;

use App\Enums\HotelReportType;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A structured report of the hotel (supplies, today, rooms or monthly balance) requested through the AI assistant.
 * It is built only from the hotel's data: there is no free text in it.
 */
class HotelReportMail extends Mailable
{
    /**
     * @param  array<string, mixed>  $data  What `AiHotelReports::build()` returned for the report type.
     */
    public function __construct(
        public readonly Hotel $hotel,
        public readonly HotelReportType $type,
        public readonly User $requestedBy,
        public readonly array $data,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('mail.hotel_report.subject', [
                'report' => $this->type->label(),
                'hotel' => $this->hotel->name,
                'date' => $this->hotel->today()->format('d/m/Y'),
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.hotel-report',
            with: [
                'date' => $this->hotel->today()->format('d/m/Y'),
                'currency' => $this->hotel->currency,
                'requesterRole' => $this->requestedBy->role?->label(),
            ],
        );
    }
}
