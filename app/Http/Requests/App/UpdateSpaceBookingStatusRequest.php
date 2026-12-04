<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\SpaceBookingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSpaceBookingStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(SpaceBookingStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Elige el nuevo estado del evento.',
            'status.enum' => 'El estado elegido no es válido. Elige uno de la lista.',
        ];
    }
}
