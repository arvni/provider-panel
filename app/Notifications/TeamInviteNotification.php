<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * Account mail: a center user invited by BION sets their password from it.
 * Not a preference-controlled notification, so it always goes out.
 */
class TeamInviteNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $url, public readonly int $validHours) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $center = $notifiable->referrer?->name;

        return (new MailMessage)
            ->subject('Your '.config('app.name').' account')
            ->greeting('Hello '.($notifiable->name ?? '').',')
            ->line('An account has been created for you'.($center ? " at {$center}" : '').'.')
            ->line('Your login email is: '.$notifiable->email)
            ->action('Set your password', $this->url)
            ->line("This link works for {$this->validHours} hours and only once. If it has expired, ask BION to send a new one.")
            ->salutation(new HtmlString('Best regards,<br>'.config('app.name')));
    }
}
