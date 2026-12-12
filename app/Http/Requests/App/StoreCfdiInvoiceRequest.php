<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\CfdiInvoiceType;
use App\Enums\Permission;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCfdiInvoiceRequest extends FormRequest
{
    /**
     * Expense invoices (purchases, supplies) are for who manages invoices; everyone else only handles income.
     */
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();

        return $this->input('type') !== CfdiInvoiceType::Expense->value || $user->can(Permission::ManageInvoices->value);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'xml' => ['required', 'file', 'extensions:xml', 'max:2048'],
            'type' => ['required', Rule::enum(CfdiInvoiceType::class)],
            'reservation_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'xml.required' => __('invoices.xml_required'),
            'xml.file' => __('invoices.xml_file'),
            'xml.extensions' => __('invoices.xml_extension'),
            'xml.max' => __('invoices.xml_max'),
            'xml.uploaded' => __('invoices.xml_uploaded'),
            'type.required' => __('invoices.type_required'),
            'type.enum' => __('invoices.type_in'),
            'reservation_id.integer' => __('invoices.reservation_integer'),
            'notes.max' => __('invoices.notes_max'),
            'notes.string' => __('invoices.notes_string'),
        ];
    }
}
