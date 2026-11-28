<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\Permission;
use App\Enums\SeasonalRateType;
use App\Rules\TenantRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSeasonalRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::ManageRooms->value);
    }

    /**
     * `hotel_id` is never accepted: the hotel always comes from the signed-in user.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'room_type_id' => [
                'nullable',
                'integer',
                TenantRule::exists('room_types', 'id'),
                Rule::requiredIf(fn (): bool => $this->input('type') === SeasonalRateType::FixedPrice->value),
            ],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'type' => ['required', Rule::enum(SeasonalRateType::class)],
            'value' => ['required', 'numeric', 'decimal:0,2'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * The allowed value depends on the type: a percentage between -90 and 500 (not 0) or a positive price.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('value') || $validator->errors()->has('type')) {
                    return;
                }

                $value = (float) $this->input('value');

                if ($this->input('type') === SeasonalRateType::Percentage->value) {
                    if ($value === 0.0) {
                        $validator->errors()->add('value', 'El porcentaje no puede ser 0. Usa un número positivo para subir el precio o negativo para bajarlo.');
                    } elseif ($value < -90 || $value > 500) {
                        $validator->errors()->add('value', 'El porcentaje debe estar entre -90 y 500.');
                    }

                    return;
                }

                if ($value <= 0 || $value > 99999999.99) {
                    $validator->errors()->add('value', 'El precio fijo debe ser mayor a $0.00 MXN.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Escribe el nombre de la temporada, por ejemplo «Semana Santa».',
            'name.max' => 'El nombre es muy largo, usa máximo 100 caracteres.',
            'room_type_id.integer' => 'El tipo de habitación elegido no es válido.',
            'room_type_id.exists' => 'El tipo de habitación elegido no existe en tu hotel. Elige uno de la lista.',
            'room_type_id.required' => 'El precio fijo necesita un tipo de habitación. Elige uno o usa un porcentaje para todo el hotel.',
            'start_date.required' => 'Elige la fecha en que empieza la temporada.',
            'start_date.date_format' => 'La fecha de inicio no es válida.',
            'end_date.required' => 'Elige la fecha en que termina la temporada.',
            'end_date.date_format' => 'La fecha de fin no es válida.',
            'end_date.after_or_equal' => 'La fecha de fin debe ser igual o posterior a la de inicio.',
            'type.required' => 'Elige cómo se calcula la tarifa.',
            'type.enum' => 'El tipo de tarifa elegido no es válido.',
            'value.required' => 'Escribe el porcentaje o el precio de la temporada.',
            'value.numeric' => 'El valor debe ser un número, por ejemplo 40 o -15.',
            'value.decimal' => 'El valor solo puede tener hasta 2 decimales.',
            'is_active.boolean' => 'El estado de la temporada no es válido.',
        ];
    }
}
