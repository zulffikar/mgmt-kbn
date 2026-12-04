<?php

namespace App\Notifications;

use App\Filament\Resources\Shifts\ShiftResource;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\Concerns\RespectsEmailPreference;
use App\Notifications\Concerns\WritesIndonesian;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the owner of a shift and its backup that a backup was set or removed. */
class ShiftBackupChanged extends Notification implements ShouldQueue
{
    use Queueable, RespectsEmailPreference, WritesIndonesian;

    public function __construct(public Shift $shift, public User $backup, public User $by, public bool $removed = false) {}

    private function title(object $notifiable): string
    {
        $owner = $this->shift->assignedUser;

        return match (true) {
            $notifiable->is($this->backup) && ! $this->removed => 'Bapak jadi cadangan untuk '.$owner->display_name,
            $notifiable->is($this->backup) => 'Bapak tidak lagi jadi cadangan untuk '.$owner->display_name,
            $this->removed => "{$this->backup->display_name} tidak lagi jadi cadangan tugas Bapak",
            default => "{$this->backup->display_name} jadi cadangan tugas Bapak",
        };
    }

    private function body(object $notifiable): string
    {
        $when = $this->shiftText($this->shift);
        $note = $this->shift->backup_note && ! $this->removed ? " Catatan: {$this->shift->backup_note}" : '';
        $who = $this->by->is($notifiable) ? '' : " (dicatat oleh {$this->by->display_name})";

        return match (true) {
            $notifiable->is($this->backup) && ! $this->removed => "Tugas {$when} milik {$this->shift->assignedUser->display_name} Bapak yang cadangkan{$who}. Pengingat akan datang sebelum tugasnya mulai.{$note}",
            $notifiable->is($this->backup) => "Tugas {$when} kembali ke {$this->shift->assignedUser->display_name}{$who}.",
            $this->removed => "Tugas {$when} kembali menjadi tanggung jawab Bapak{$who}.",
            default => "Tugas {$when} tetap atas nama Bapak, tetapi {$this->backup->display_name} yang menggantikan{$who}.{$note}",
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->friendlyMail($notifiable)
            ->subject($this->title($notifiable))
            ->line($this->body($notifiable))
            ->action('Lihat jadwal', ShiftResource::getUrl('index'));
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title($this->title($notifiable))
            ->body($this->body($notifiable))
            ->icon('heroicon-o-hand-raised')
            ->actions([Action::make('open')->label('Lihat jadwal')->url(ShiftResource::getUrl('index'))])
            ->getDatabaseMessage();
    }
}
