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
            ->subject('Email Bapak sudah terdaftar')
            ->greeting("Halo {$notifiable->display_name},")
            ->line('Email ini sekarang terhubung dengan Kebun Komunal. Di sini Bapak akan menerima jadwal bulanan, pengingat tugas, permintaan tukar jadwal, dan kabar telur.')
            ->line('Tidak mau menerima email? Matikan kapan saja di halaman Profil. Lonceng di aplikasi tetap menyala.');
    }
}
