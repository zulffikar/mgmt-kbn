<?php

namespace App\Notifications;

use App\Filament\Resources\Shifts\ShiftResource;
use App\Models\Shift;
use App\Models\Task;
use App\Models\User;
use App\Notifications\Concerns\RespectsEmailPreference;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ShiftReminder extends Notification implements ShouldQueue
{
    use Queueable, RespectsEmailPreference;

    /** @param  User|null  $askedBy  the member who pressed Remind; null for the automatic reminder */
    public function __construct(public Shift $shift, public ?User $askedBy = null) {}

    private function when(): string
    {
        $day = $this->shift->date->isToday() ? 'today' : ($this->shift->date->isTomorrow() ? 'tomorrow' : $this->shift->date->format('l'));

        return $this->shift->session->getLabel().' shift '.$day.', '
            .substr($this->shift->starts_at, 0, 5).'–'.substr($this->shift->ends_at, 0, 5);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Reminder: '.$this->when())
            ->greeting("Hi {$notifiable->display_name},");

        if ($this->askedBy) {
            $mail->line("{$this->askedBy->display_name} asked us to remind you.");
        }

        return $mail
            ->line("You're on the {$this->when()} ({$this->shift->date->format('l, j F')}).")
            ->line('Tasks: '.Task::active()->pluck('name')->join(', ').'.')
            ->line('Remember to fill in the shift report with the eggs collected.')
            ->action('Open schedule', ShiftResource::getUrl('index'));
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title(($this->askedBy ? "{$this->askedBy->display_name} reminds you: " : 'Reminder: ').$this->when())
            ->icon('heroicon-o-bell-alert')
            ->actions([Action::make('open')->label('Open schedule')->url(ShiftResource::getUrl('index'))])
            ->getDatabaseMessage();
    }
}
