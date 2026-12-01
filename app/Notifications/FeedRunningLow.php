<?php

namespace App\Notifications;

use App\Filament\Resources\FeedPurchases\FeedPurchaseResource;
use App\Models\FeedPurchase;
use App\Notifications\Concerns\RespectsEmailPreference;
use App\Notifications\Concerns\WritesIndonesian;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** Tells the admins that the feed in use is expected to run out soon. */
class FeedRunningLow extends Notification implements ShouldQueue
{
    use Queueable, RespectsEmailPreference, WritesIndonesian;

    public function __construct(public FeedPurchase $lot, public Carbon $endsOn, public int $daysLeft) {}

    private function title(): string
    {
        return $this->daysLeft > 0 ? "Pakan ayam habis sekitar {$this->daysLeft} hari lagi" : 'Pakan ayam diperkirakan habis sekarang';
    }

    private function body(): string
    {
        return "Pakan yang dipakai sejak {$this->lot->started_on->translatedFormat('j F')} diperkirakan habis sekitar {$this->endsOn->translatedFormat('l, j F')}."
            .($this->daysLeft > 0 ? " Itu sekitar {$this->daysLeft} hari lagi." : ' Sudah saatnya membeli pakan berikutnya.');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->friendlyMail($notifiable)
            ->subject($this->title())
            ->line($this->body())
            ->line('Sudah waktunya menyiapkan pembelian pakan berikutnya ya.')
            ->action('Lihat catatan pakan', FeedPurchaseResource::getUrl('index'));
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title($this->title())
            ->body($this->body())
            ->icon('heroicon-o-shopping-bag')
            ->actions([Action::make('open')->label('Lihat catatan pakan')->url(FeedPurchaseResource::getUrl('index'))])
            ->getDatabaseMessage();
    }
}
