<?php

namespace App\Notifications;

use App\Enums\SwapStatus;
use App\Filament\Resources\Shifts\ShiftResource;
use App\Models\SwapRequest;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the other member that a swap request was accepted, declined, cancelled, or expired. */
class SwapRequestUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SwapRequest $swap) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function title(): string
    {
        return match ($this->swap->status) {
            SwapStatus::Accepted => "{$this->swap->recipient->display_name} accepted your swap request",
            SwapStatus::Declined => "{$this->swap->recipient->display_name} declined your swap request",
            SwapStatus::Cancelled => "{$this->swap->requester->display_name} cancelled their swap request",
            SwapStatus::Expired => 'Your swap request expired',
            SwapStatus::Pending => 'Swap request pending',
        };
    }

    private function body(): string
    {
        return match ($this->swap->status) {
            SwapStatus::Accepted => 'The schedule is updated: '.$this->swap->summary(),
            SwapStatus::Expired => 'It was not answered before the shift started, so the schedule is unchanged: '.$this->swap->summary(),
            default => 'The schedule is unchanged: '.$this->swap->summary(),
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->greeting("Hi {$notifiable->display_name},")
            ->line($this->body())
            ->action('Open schedule', ShiftResource::getUrl('index'));
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title($this->title())
            ->body($this->body())
            ->icon('heroicon-o-arrows-right-left')
            ->actions([Action::make('open')->label('Open schedule')->url(ShiftResource::getUrl('index'))])
            ->getDatabaseMessage();
    }
}
