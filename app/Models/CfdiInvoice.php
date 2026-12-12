<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CfdiInvoiceType;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\CfdiInvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stamped CFDI kept by the hotel. `hotel_id` and `uploaded_by` are not fillable: the action that stores it sets them.
 *
 * `xml_content` is the original XML text, which can weigh up to 2 MB. It is hidden from every array or JSON form of
 * the model, and lists must read `METADATA_COLUMNS` only so it is never loaded just to show a row.
 */
#[Fillable([
    'type',
    'reservation_id',
    'uuid',
    'serie',
    'folio',
    'emisor_rfc',
    'emisor_name',
    'receptor_rfc',
    'receptor_name',
    'subtotal',
    'total',
    'currency',
    'issued_at',
    'notes',
    'xml_content',
])]
#[Hidden(['xml_content'])]
class CfdiInvoice extends Model
{
    /** @use HasFactory<CfdiInvoiceFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * Every column except the XML: what a list, a relation or a summary may read.
     *
     * @var list<string>
     */
    public const METADATA_COLUMNS = [
        'id',
        'hotel_id',
        'type',
        'reservation_id',
        'uuid',
        'serie',
        'folio',
        'emisor_rfc',
        'emisor_name',
        'receptor_rfc',
        'receptor_name',
        'subtotal',
        'total',
        'currency',
        'issued_at',
        'notes',
        'uploaded_by',
        'created_at',
        'updated_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CfdiInvoiceType::class,
            'subtotal' => 'decimal:2',
            'total' => 'decimal:2',
            'issued_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Serie and folio together (`A 1024`), or the UUID when the invoice has neither.
     */
    public function reference(): ?string
    {
        $folio = trim(($this->serie ?? '').' '.($this->folio ?? ''));

        return $folio !== '' ? $folio : $this->uuid;
    }

    /**
     * The other side of the invoice: the client of an income invoice, the supplier of an expense one.
     *
     * @return array{name: string|null, rfc: string|null}
     */
    public function counterparty(): array
    {
        return $this->type === CfdiInvoiceType::Income
            ? ['name' => $this->receptor_name, 'rfc' => $this->receptor_rfc]
            : ['name' => $this->emisor_name, 'rfc' => $this->emisor_rfc];
    }
}
