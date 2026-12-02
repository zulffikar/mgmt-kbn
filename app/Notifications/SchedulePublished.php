<?php

namespace App\Notifications;

use App\Filament\Resources\Shifts\ShiftResource;
use App\Models\ScheduleMonth;
use App\Notifications\Concerns\RespectsEmailPreference;
use App\Notifications\Concerns\WritesIndonesian;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SchedulePublished extends Notification implements ShouldQueue
{
    use Queueable, RespectsEmailPreference, WritesIndonesian;

    public function __construct(public ScheduleMonth $month) {}

    public function toMail(object $notifiable): MailMessage
    {
        $month = $this->month->month->translatedFormat('F Y');
        $mail = $this->friendlyMail($notifiable)
            ->subject("Jadwal tugas {$month} sudah keluar")
            ->line("Jadwal tugas {$month} sudah terbit. Ini giliran Bapak:");

        foreach ($this->shifts($notifiable) as $shift) {
            $mail->line('- '.$this->shiftText($shift));
        }

        return $mail
            ->line('Mau masuk ke kalender HP? Unduh file jadwalnya di sini lalu buka: '.route('calendar.month', $this->month))
            ->line('Kalau ada yang berhalangan, tukar jadwal dengan anggota lain lewat halaman Jadwal ya. Tidak perlu izin admin.')
            ->action('Lihat jadwal', ShiftResource::getUrl('index'));
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title('Jadwal tugas '.$this->month->month->translatedFormat('F Y').' sudah terbit')
            ->body('Bapak punya '.$this->shifts($notifiable)->count().' giliran bulan ini.')
            ->icon('heroicon-o-calendar-days')
            ->actions([Action::make('open')->label('Lihat jadwal')->url(ShiftResource::getUrl('index'))])
            ->getDatabaseMessage();
    }

    private function shifts(object $notifiable)
    {
        return $this->month->shifts()->where('assigned_user_id', $notifiable->id)->chronological()->get();
    }
}
