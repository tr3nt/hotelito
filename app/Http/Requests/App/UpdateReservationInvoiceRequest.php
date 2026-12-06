<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\InvoiceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReservationInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The endpoint is already protected by can:access_front_desk middleware in routes.
        // The FormRequest is applied to all users who can access the endpoint.
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'requires_invoice' => ['required', 'boolean'],
            'invoice_status' => ['nullable', Rule::enum(InvoiceStatus::class)],
            'invoice_folio' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'requires_invoice.required' => 'Indica si la reservación requiere factura.',
            'requires_invoice.boolean' => 'El valor de "requiere factura" no es válido.',
            'invoice_status.enum' => 'El estado de facturación no es válido.',
            'invoice_folio.max' => 'El folio de factura es muy largo, usa máximo 60 caracteres.',
        ];
    }
}
