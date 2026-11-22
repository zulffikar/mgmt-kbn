<?php

namespace App\Notifications;

use App\Filament\Resources\Shifts\ShiftResource;
use App\Models\ScheduleMonth;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SchedulePublished extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ScheduleMonth $month) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Your schedule for '.$this->month->month->format('F Y'))
            ->greeting("Hi {$notifiable->display_name},")
            ->line('The schedule for '.$this->month->month->format('F Y').' is published. Your shifts:');

        foreach ($this->shifts($notifiable) as $shift) {
            $mail->line('- '.$shift->label().', '.substr($shift->starts_at, 0, 5).'–'.substr($shift->ends_at, 0, 5));
        }

        return $mail
            ->line("Can't make it? Ask another member to swap from the Schedule page.")
            ->action('Open schedule', ShiftResource::getUrl('index'));
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title('Schedule for '.$this->month->month->format('F Y').' published')
            ->body('You have '.$this->shifts($notifiable)->count().' shifts this month.')
            ->icon('heroicon-o-calendar-days')
            ->actions([Action::make('open')->label('Open schedule')->url(ShiftResource::getUrl('index'))])
            ->getDatabaseMessage();
    }

    private function shifts(object $notifiable)
    {
        return $this->month->shifts()->where('assigned_user_id', $notifiable->id)->chronological()->get();
    }
}
