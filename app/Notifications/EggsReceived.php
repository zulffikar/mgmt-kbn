<?php

namespace App\Notifications;

use App\Filament\Resources\EggDistributions\EggDistributionResource;
use App\Models\EggDistribution;
use App\Notifications\Concerns\RespectsEmailPreference;
use App\Notifications\Concerns\WritesIndonesian;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a family that eggs were recorded for it. */
class EggsReceived extends Notification implements ShouldQueue
{
    use Queueable, RespectsEmailPreference, WritesIndonesian;

    public function __construct(public EggDistribution $distribution) {}

    private function text(): string
    {
        return "Alhamdulillah, {$this->distribution->quantity} butir telur sudah dicatat untuk keluarga Bapak pada {$this->distribution->distributed_on->translatedFormat('l, j F')}.";
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->friendlyMail($notifiable)
            ->subject("Ada {$this->distribution->quantity} butir telur untuk keluarga Bapak")
            ->line($this->text());

        if ($this->distribution->notes) {
            $mail->line("Catatan: {$this->distribution->notes}");
        }

        return $mail
            ->line('Selamat menikmati.')
            ->action('Lihat catatan telur', EggDistributionResource::getUrl('index'));
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title("Ada {$this->distribution->quantity} butir telur untuk keluarga Bapak")
            ->body($this->text())
            ->icon('heroicon-o-gift')
            ->actions([Action::make('open')->label('Lihat catatan telur')->url(EggDistributionResource::getUrl('index'))])
            ->getDatabaseMessage();
    }
}
