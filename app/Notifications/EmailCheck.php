<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent once after the first-login pop-up, so the member knows the address works. */
class EmailCheck extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your email works')
            ->greeting("Hi {$notifiable->display_name},")
            ->line('This address is now set up for Kebun Komunal. You will get your monthly schedule, shift reminders, swap requests, and egg records here.')
            ->line('You can turn emails off any time on your Profile page. The bell in the app keeps working either way.');
    }
}
