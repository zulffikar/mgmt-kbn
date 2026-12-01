<?php

namespace App\Notifications;

use App\Enums\SwapStatus;
use App\Filament\Resources\Shifts\ShiftResource;
use App\Models\SwapRequest;
use App\Notifications\Concerns\RespectsEmailPreference;
use App\Notifications\Concerns\WritesIndonesian;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the other member that a swap request was accepted, declined, cancelled, or expired. */
class SwapRequestUpdated extends Notification implements ShouldQueue
{
    use Queueable, RespectsEmailPreference, WritesIndonesian;

    public function __construct(public SwapRequest $swap) {}

    private function title(): string
    {
        return match ($this->swap->status) {
            SwapStatus::Accepted => "{$this->swap->recipient->display_name} setuju tukar jadwal",
            SwapStatus::Declined => "{$this->swap->recipient->display_name} belum bisa tukar jadwal",
            SwapStatus::Cancelled => "{$this->swap->requester->display_name} membatalkan permintaan tukar jadwal",
            SwapStatus::Expired => 'Permintaan tukar jadwal Bapak hangus',
            SwapStatus::Pending => 'Permintaan tukar jadwal masih menunggu jawaban',
        };
    }

    private function body(): string
    {
        $summary = $this->swapSummary($this->swap);

        return match ($this->swap->status) {
            SwapStatus::Accepted => "Terima kasih, {$this->swap->recipient->display_name} sudah menyanggupi. Jadwal sudah diperbarui: {$summary}.",
            SwapStatus::Declined => "Jadwal tidak berubah: {$summary}. Coba tanya anggota lain ya.",
            SwapStatus::Expired => "Belum dijawab sampai tugasnya mulai, jadi jadwal tidak berubah: {$summary}.",
            default => "Jadwal tidak berubah: {$summary}.",
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->friendlyMail($notifiable)
            ->subject($this->title())
            ->line($this->body())
            ->action('Lihat jadwal', ShiftResource::getUrl('index'));
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title($this->title())
            ->body($this->body())
            ->icon('heroicon-o-arrows-right-left')
            ->actions([Action::make('open')->label('Lihat jadwal')->url(ShiftResource::getUrl('index'))])
            ->getDatabaseMessage();
    }
}
