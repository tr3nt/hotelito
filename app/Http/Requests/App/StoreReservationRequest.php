<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\PaymentMethod;
use App\Enums\ReservationSource;
use App\Rules\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The status is never accepted here: new reservations start as confirmed and change through the status endpoint.
     * A deposit (`paid_amount`) becomes a payment; it is only accepted when creating.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'room_id' => ['required', 'integer', TenantRule::exists('rooms', 'id')],
            'guest_id' => ['required', 'integer', TenantRule::exists('guests', 'id')->whereNull('deleted_at')],
            'check_in_date' => ['required', 'date_format:Y-m-d'],
            'check_out_date' => ['required', 'date_format:Y-m-d', 'after:check_in_date'],
            'adults' => ['required', 'integer', 'min:1', 'max:20'],
            'children' => ['nullable', 'integer', 'min:0', 'max:20'],
            'nightly_rate' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'paid_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'source' => ['required', Rule::enum(ReservationSource::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'room_id.required' => 'Elige la habitación.',
            'room_id.integer' => 'La habitación elegida no es válida.',
            'room_id.exists' => 'La habitación elegida no existe en tu hotel. Elige una de la lista.',
            'guest_id.required' => 'Elige al huésped.',
            'guest_id.integer' => 'El huésped elegido no es válido.',
            'guest_id.exists' => 'El huésped elegido no existe en tu hotel. Búscalo de nuevo en la lista.',
            'check_in_date.required' => 'Elige la fecha de entrada.',
            'check_in_date.date_format' => 'La fecha de entrada no es válida.',
            'check_out_date.required' => 'Elige la fecha de salida.',
            'check_out_date.date_format' => 'La fecha de salida no es válida.',
            'check_out_date.after' => 'La fecha de salida debe ser posterior a la de entrada.',
            'adults.required' => 'Indica cuántos adultos se hospedan.',
            'adults.integer' => 'El número de adultos debe ser un número entero.',
            'adults.min' => 'Debe haber al menos 1 adulto.',
            'adults.max' => 'El máximo permitido es de 20 adultos.',
            'children.integer' => 'El número de niños debe ser un número entero.',
            'children.min' => 'El número de niños no puede ser negativo.',
            'children.max' => 'El máximo permitido es de 20 niños.',
            'nightly_rate.numeric' => 'La tarifa por noche debe ser un número, por ejemplo 1450 o 1450.50.',
            'nightly_rate.decimal' => 'La tarifa por noche solo puede tener hasta 2 decimales.',
            'nightly_rate.min' => 'La tarifa por noche no puede ser negativa.',
            'nightly_rate.max' => 'La tarifa por noche es demasiado alta. Revisa el monto.',
            'paid_amount.numeric' => 'El monto pagado debe ser un número, por ejemplo 500 o 500.50.',
            'paid_amount.decimal' => 'El monto pagado solo puede tener hasta 2 decimales.',
            'paid_amount.min' => 'El monto pagado no puede ser negativo.',
            'paid_amount.max' => 'El monto pagado es demasiado alto. Revisa el monto.',
            'payment_method.enum' => 'La forma de pago del anticipo no es válida. Elige una de la lista.',
            'source.required' => 'Elige cómo llegó la reserva.',
            'source.enum' => 'El origen elegido no es válido. Elige uno de la lista.',
            'notes.max' => 'Las notas son muy largas, usa máximo 2,000 caracteres.',
        ];
    }
}
