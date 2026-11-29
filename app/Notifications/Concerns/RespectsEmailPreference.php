<?php

namespace App\Notifications\Concerns;

/** Sends by email only when the member has email notifications on; the in-app bell always gets it. */
trait RespectsEmailPreference
{
    public function via(object $notifiable): array
    {
        return $notifiable->notificationChannels();
    }
}
