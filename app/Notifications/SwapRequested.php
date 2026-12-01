<?php

namespace App\Notifications;

use App\Filament\Resources\SwapRequests\SwapRequestResource;
use App\Models\SwapRequest;
use App\Notifications\Concerns\RespectsEmailPreference;
use App\Notifications\Concerns\WritesIndonesian;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent to the member who is asked to take over or swap a shift. */
class SwapRequested extends Notification implements ShouldQueue
{
    use Queueable, RespectsEmailPreference, WritesIndonesian;

    public function __construct(public SwapRequest $swap) {}

    public function toMail(object $notifiable): MailMessage
    {
        $requester = $this->swap->requester->display_name;
        $mail = $this->friendlyMail($notifiable)
            ->subject("{$requester} minta tolong tukar jadwal")
            ->line("{$requester} minta tolong Bapak mengambil tugas {$this->swap->requesterShift->longLabel()}, jam {$this->swap->requesterShift->timeRange()}.");

        if ($this->swap->recipientShift) {
            $mail->line("Sebagai gantinya, beliau mengambil tugas Bapak {$this->swap->recipientShift->longLabel()}, jam {$this->swap->recipientShift->timeRange()}.");
        }

        if ($this->swap->message) {
            $mail->line("Pesan dari {$requester}: \"{$this->swap->message}\"");
        }

        return $mail
            ->line('Jadwal belum berubah sebelum Bapak menerima. Kalau tidak dijawab sampai tugasnya mulai, permintaan ini hangus sendiri.')
            ->action('Terima atau tolak', SwapRequestResource::getUrl('index'));
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title("Permintaan tukar jadwal dari {$this->swap->requester->display_name}")
            ->body($this->swapSummary($this->swap))
            ->icon('heroicon-o-arrows-right-left')
            ->actions([Action::make('open')->label('Terima atau tolak')->url(SwapRequestResource::getUrl('index'))])
            ->getDatabaseMessage();
    }
}
