<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email with the link to choose a new password, in Mexican Spanish.
 */
class ResetPasswordNotification extends Notification
{
    public function __construct(public readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject(__('password-reset.mail.subject'))
            ->greeting(__('password-reset.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('password-reset.mail.intro'))
            ->action(__('password-reset.mail.action'), $this->resetUrl($notifiable))
            ->line(__('password-reset.mail.expiration', ['count' => $minutes]))
            ->line(__('password-reset.mail.ignore'))
            ->salutation(__('password-reset.mail.salutation'));
    }

    private function resetUrl(User $notifiable): string
    {
        return url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));
    }
}
