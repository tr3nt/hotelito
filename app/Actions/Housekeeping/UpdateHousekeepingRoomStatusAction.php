<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Enums\RoomStatus;
use App\Models\Room;
use Illuminate\Support\Facades\DB;

class UpdateHousekeepingRoomStatusAction
{
    /**
     * Mark a room as clean and available, or report a maintenance problem.
     *
     * The room `notes` hold the failure report while the room is in maintenance:
     * - Reporting a failure stores the description as the room's notes.
     * - Marking the room available after a repair clears that report, unless new notes are given.
     * - Marking a cleaned room available keeps whatever notes the hotel left on it.
     */
    public function handle(Room $room, RoomStatus $status, ?string $notes): Room
    {
        return DB::transaction(function () use ($room, $status, $notes): Room {
            $current = Room::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();
            $wasInMaintenance = $current->status === RoomStatus::Maintenance;

            $current->status = $status;

            if ($notes !== null) {
                $current->notes = $notes;
            } elseif ($status === RoomStatus::Available && $wasInMaintenance) {
                $current->notes = null;
            }

            $current->save();

            return $current;
        });
    }
}
