<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Actions\Reservations\RecordReservationChargeAction;
use App\Enums\ChargeCategory;
use App\Models\Reservation;
use App\Models\ReservationCharge;
use App\Models\Room;
use App\Models\Supply;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordMinibarChargeAction
{
    public function __construct(private RecordReservationChargeAction $recordCharge) {}

    /**
     * Charge a minibar product consumed in a room to the guest who is staying there.
     * The price always comes from the supply, never from the request, and the reservation totals are recalculated.
     *
     * @throws ValidationException When nobody is checked in to the room.
     */
    public function handle(Room $room, Supply $supply, User $user, int $quantity, ?string $notes): ReservationCharge
    {
        return DB::transaction(function () use ($room, $supply, $user, $quantity, $notes): ReservationCharge {
            $reservation = Reservation::query()
                ->where('room_id', $room->id)
                ->checkedIn()
                ->lockForUpdate()
                ->first();

            if ($reservation === null) {
                throw ValidationException::withMessages(['room' => __('supplies.room_not_occupied')]);
            }

            return $this->recordCharge->handle($reservation, $user, [
                'category' => ChargeCategory::Bar,
                'description' => 'Frigobar: '.$supply->name,
                'quantity' => $quantity,
                'unit_price' => $supply->sale_price,
                'notes' => $notes,
            ]);
        });
    }
}
