<?php

namespace App\Notifications\Concerns;

use App\Models\Shift;
use App\Models\SwapRequest;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Friendly Indonesian wording shared by the notifications. Members are addressed as "Bapak".
 * Dates and session names follow the app locale, which is Indonesian while a notification is
 * being built (User::preferredLocale()).
 */
trait WritesIndonesian
{
    protected function friendlyMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->greeting("Halo {$notifiable->display_name},");
    }

    /** For example "Rabu, 2 Desember · Pagi, 05.00–08.00". */
    protected function shiftText(Shift $shift): string
    {
        return $shift->longLabel().', '.$shift->timeRange();
    }

    /** For example "Pak Ferandy mengambil tugas Selasa, 24 November · Pagi milik Pak Hernu". */
    protected function swapSummary(SwapRequest $swap): string
    {
        $text = "{$swap->recipient->display_name} mengambil tugas {$swap->requesterShift->longLabel()} milik {$swap->requester->display_name}";

        return $swap->recipientShift
            ? $text."; {$swap->requester->display_name} mengambil tugas {$swap->recipientShift->longLabel()} milik {$swap->recipient->display_name}"
            : $text.' (tanpa tugas pengganti)';
    }
}
