<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\RoomStatus;
use App\Models\Room;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Housekeeping can only make a room available again or report a maintenance problem.
 */
class UpdateHousekeepingRoomRequest extends FormRequest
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
            'status' => ['required', Rule::enum(RoomStatus::class)->only([RoomStatus::Available, RoomStatus::Maintenance])],
            'notes' => ['nullable', 'string', 'max:500', 'required_if:status,'.RoomStatus::Maintenance->value],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('notes'))) {
            $this->merge(['notes' => trim($this->input('notes'))]);
        }
    }

    /**
     * Rooms taken out of service are not part of the cleaning flow.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Room $room */
                $room = $this->route('room');

                if ($room->status === RoomStatus::OutOfService) {
                    $validator->errors()->add('status', __('housekeeping.room_out_of_service', ['name' => $room->name]));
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
            'status.required' => 'Elige qué quieres hacer con la habitación.',
            'status.enum' => 'Solo puedes marcar la habitación como limpia y disponible o reportar una falla de mantenimiento.',
            'notes.required_if' => 'Cuéntanos qué falló para que mantenimiento pueda revisarlo.',
            'notes.max' => 'La nota es muy larga, usa máximo 500 caracteres.',
        ];
    }
}
