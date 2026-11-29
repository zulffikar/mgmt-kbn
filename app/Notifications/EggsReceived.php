<?php

namespace App\Notifications;

use App\Filament\Resources\EggDistributions\EggDistributionResource;
use App\Models\EggDistribution;
use App\Notifications\Concerns\RespectsEmailPreference;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a family that eggs were recorded for it. */
class EggsReceived extends Notification implements ShouldQueue
{
    use Queueable, RespectsEmailPreference;

    public function __construct(public EggDistribution $distribution) {}

    private function text(): string
    {
        return "{$this->distribution->quantity} eggs were recorded for your family on {$this->distribution->distributed_on->format('l, j F')}.";
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("{$this->distribution->quantity} eggs for your family")
            ->greeting("Hi {$notifiable->display_name},")
            ->line($this->text());

        if ($this->distribution->notes) {
            $mail->line("Note: {$this->distribution->notes}");
        }

        return $mail->action('See all egg records', EggDistributionResource::getUrl('index'));
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title("{$this->distribution->quantity} eggs for your family")
            ->body($this->text())
            ->icon('heroicon-o-gift')
            ->actions([Action::make('open')->label('See egg records')->url(EggDistributionResource::getUrl('index'))])
            ->getDatabaseMessage();
    }
}
