<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\SupplyStatus;
use App\Models\Supply;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Short email, in Mexican Spanish, that tells owners and managers a supply is running low or is out.
 */
class LowSupplyAlertNotification extends Notification
{
    public function __construct(
        public readonly Supply $supply,
        public readonly User $reportedBy,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $hotel = $this->supply->hotel->name;
        $subjectKey = $this->supply->status === SupplyStatus::OutOfStock ? 'subject_out_of_stock' : 'subject_low';

        $message = (new MailMessage)
            ->subject(__('supplies.mail.'.$subjectKey, ['hotel' => $hotel, 'supply' => $this->supply->name]))
            ->greeting(__('supplies.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('supplies.mail.intro', [
                'hotel' => $hotel,
                'supply' => $this->supply->name,
                'category' => $this->supply->category->label(),
                'status' => $this->supply->status->label(),
            ]));

        if ($this->supply->notes !== null && $this->supply->notes !== '') {
            $message->line(__('supplies.mail.note', ['notes' => $this->supply->notes]));
        }

        return $message
            ->line(__('supplies.mail.reported_by', ['user' => $this->reportedBy->name]))
            ->action(__('supplies.mail.action'), url(route('app.housekeeping.index', ['tab' => 'supplies'], false)))
            ->line(__('supplies.mail.outro'))
            ->salutation(__('supplies.mail.salutation'));
    }
}
