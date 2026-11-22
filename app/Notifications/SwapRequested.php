<?php

namespace App\Notifications;

use App\Filament\Resources\SwapRequests\SwapRequestResource;
use App\Models\SwapRequest;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent to the member who is asked to take over or swap a shift. */
class SwapRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SwapRequest $swap) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("{$this->swap->requester->display_name} asks you to ".($this->swap->recipient_shift_id ? 'swap shifts' : 'take a shift'))
            ->greeting("Hi {$notifiable->display_name},")
            ->line($this->swap->summary());

        if ($this->swap->message) {
            $mail->line("Message: \"{$this->swap->message}\"");
        }

        return $mail
            ->line('Nothing changes until you accept. The request expires when the shift starts.')
            ->action('Accept or decline', SwapRequestResource::getUrl('index'));
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title('Swap request from '.$this->swap->requester->display_name)
            ->body($this->swap->summary())
            ->icon('heroicon-o-arrows-right-left')
            ->actions([Action::make('open')->label('Accept or decline')->url(SwapRequestResource::getUrl('index'))])
            ->getDatabaseMessage();
    }
}
