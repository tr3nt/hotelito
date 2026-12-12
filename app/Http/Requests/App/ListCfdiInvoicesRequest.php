<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListCfdiInvoicesRequest extends FormRequest
{
    /**
     * Looking at the expense tab needs the permission to manage invoices; a receptionist gets a 403, not an empty list.
     */
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();

        return $this->query('tab') !== 'expense' || $user->can(Permission::ManageInvoices->value);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'tab' => ['nullable', Rule::in(['income', 'expense', 'converter'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tab.in' => __('invoices.tab_in'),
            'date_from.date_format' => __('invoices.date_invalid'),
            'date_to.date_format' => __('invoices.date_invalid'),
            'search.max' => __('invoices.search_max'),
        ];
    }
}
