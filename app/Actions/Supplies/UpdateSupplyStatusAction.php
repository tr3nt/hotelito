<?php

declare(strict_types=1);

namespace App\Actions\Supplies;

use App\Enums\SupplyStatus;
use App\Enums\UserRole;
use App\Models\Supply;
use App\Models\User;
use App\Notifications\LowSupplyAlertNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class UpdateSupplyStatusAction
{
    /**
     * One alert email per supply in this many seconds (6 hours), however many times the traffic light is toggled.
     */
    public const ALERT_COOLDOWN_SECONDS = 21600;

    /**
     * Change the traffic light of a supply and remember who did it and when.
     *
     * - A note replaces the previous one. Without a note, going back to "sufficient" clears the old note
     *   (it described the shortage), and any other change keeps it.
     * - Owners and managers get an email only when the status CHANGES to low or out of stock,
     *   so repeating the same report never sends the alert twice.
     * - A supply sends at most one alert every 6 hours, so toggling the buttons by mistake does not flood the inbox
     *   (and the mail provider's quota).
     */
    public function handle(Supply $supply, User $user, SupplyStatus $status, ?string $notes): Supply
    {
        $previous = null;

        $updated = DB::transaction(function () use ($supply, $user, $status, $notes, &$previous): Supply {
            $current = Supply::query()->whereKey($supply->id)->lockForUpdate()->firstOrFail();
            $previous = $current->status;

            $current->status = $status;

            if ($notes !== null) {
                $current->notes = $notes;
            } elseif ($status === SupplyStatus::Sufficient) {
                $current->notes = null;
            }

            $current->status_updated_by = $user->id;
            $current->status_updated_at = now();
            $current->save();

            return $current;
        });

        if ($previous !== $status && $status->needsRestock()) {
            $this->alertTeam($updated, $user);
        }

        return $updated->load('updatedBy');
    }

    public static function alertCooldownKey(int $supplyId): string
    {
        return "supply-alert:{$supplyId}";
    }

    /**
     * Active owners and managers of the hotel, except the person who made the report.
     * A mail problem is reported but never blocks the cleaning staff.
     */
    private function alertTeam(Supply $supply, User $reporter): void
    {
        $recipients = User::query()
            ->where('hotel_id', $supply->hotel_id)
            ->where('is_active', true)
            ->whereIn('role', [UserRole::Owner->value, UserRole::Manager->value])
            ->whereKeyNot($reporter->id)
            ->get();

        if ($recipients->isEmpty()) {
            return;
        }

        // The cooldown starts when an alert really goes out, not when one is skipped or fails.
        $cooldownKey = self::alertCooldownKey($supply->id);

        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            return;
        }

        try {
            Notification::send($recipients, new LowSupplyAlertNotification($supply, $reporter));
            RateLimiter::hit($cooldownKey, self::ALERT_COOLDOWN_SECONDS);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
