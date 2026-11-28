<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use Illuminate\Support\Arr;

/**
 * A reservation is edited with the same rules used to create it, except the money:
 * once created, the paid amount only changes by recording or deleting payments.
 */
class UpdateReservationRequest extends StoreReservationRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return Arr::except(parent::rules(), ['paid_amount', 'payment_method']);
    }
}
