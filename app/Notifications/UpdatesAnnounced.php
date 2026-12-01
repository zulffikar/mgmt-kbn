<?php

namespace App\Notifications;

use App\Filament\Pages\WhatsNew;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/** One bell notification per release for the admins: what was updated. No email. */
class UpdatesAnnounced extends Notification
{
    /** @param  Collection<int, array{title: string}>  $entries */
    public function __construct(public Collection $entries) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $count = $this->entries->count();

        return FilamentNotification::make()
            ->title($count === 1 ? 'Pembaruan baru: '.$this->entries->first()['title'] : "{$count} pembaruan baru di aplikasi")
            ->body($this->entries->pluck('title')->join(', '))
            ->icon('heroicon-o-sparkles')
            ->actions([Action::make('open')->label('Lihat pembaruan')->url(WhatsNew::getUrl())])
            ->getDatabaseMessage();
    }
}
