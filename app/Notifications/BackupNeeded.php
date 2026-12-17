<?php

namespace App\Notifications;

use App\Filament\Pages\Dashboard;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\Concerns\RespectsEmailPreference;
use App\Notifications\Concerns\WritesIndonesian;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection as BaseCollection;

/**
 * Asks every other active member to cover one or more shifts of $owner: one shift the owner asked help
 * for, or all their shifts in an Away period. Whoever can, presses Cover in the app.
 */
class BackupNeeded extends Notification implements ShouldQueue
{
    use Queueable, RespectsEmailPreference, WritesIndonesian;

    /** @param  Collection<int, Shift>  $shifts */
    public function __construct(public User $owner, public Collection $shifts, public ?string $note = null) {}

    /** Everyone active except the owner and whoever made the request. */
    public static function sendToEveryone(User $owner, BaseCollection $shifts, ?string $note, User $by): void
    {
        $notification = new self($owner, new Collection($shifts->all()), $note);

        User::where('is_active', true)
            ->whereKeyNot([$owner->id, $by->id])
            ->get()
            ->each->notify($notification);
    }

    private function title(): string
    {
        return $this->shifts->count() === 1
            ? "{$this->owner->display_name} butuh pengganti tugas {$this->shifts->first()->longLabel()}"
            : "{$this->owner->display_name} butuh pengganti untuk {$this->shifts->count()} tugas";
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->friendlyMail($notifiable)
            ->subject($this->title())
            ->line("{$this->owner->display_name} berhalangan dan butuh pengganti untuk tugas berikut:");

        foreach ($this->shifts as $shift) {
            $mail->line('- '.$this->shiftText($shift));
        }

        if ($this->note) {
            $mail->line("Catatan dari {$this->owner->display_name}: \"{$this->note}\"");
        }

        return $mail
            ->line('Kalau Bapak bisa menggantikan, buka aplikasi lalu tekan **Cover** pada tugasnya. Siapa yang lebih dulu menekan, dialah penggantinya, dan yang lain akan melihat tugasnya sudah terisi.')
            ->action('Lihat yang butuh pengganti', Dashboard::getUrl());
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title($this->title())
            ->body($this->shifts->map(fn (Shift $shift) => $this->shiftText($shift))->join('; ').($this->note ? ". Catatan: {$this->note}" : ''))
            ->icon('heroicon-o-question-mark-circle')
            ->actions([Action::make('open')->label('Bisa menggantikan?')->url(Dashboard::getUrl())])
            ->getDatabaseMessage();
    }
}
