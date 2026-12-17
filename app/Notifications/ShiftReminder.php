<?php

namespace App\Notifications;

use App\Filament\Resources\Shifts\ShiftResource;
use App\Models\Shift;
use App\Models\Task;
use App\Models\User;
use App\Notifications\Concerns\RespectsEmailPreference;
use App\Notifications\Concerns\WritesIndonesian;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ShiftReminder extends Notification implements ShouldQueue
{
    use Queueable, RespectsEmailPreference, WritesIndonesian;

    /** @param  User|null  $askedBy  the member who pressed Remind; null for the automatic reminder */
    public function __construct(public Shift $shift, public ?User $askedBy = null) {}

    private function day(): string
    {
        return $this->shift->date->isToday() ? 'hari ini' : ($this->shift->date->isTomorrow() ? 'besok' : $this->shift->date->translatedFormat('l'));
    }

    /** For example "Pagi besok, 05.00–08.00". */
    private function when(): string
    {
        return "{$this->shift->session->getLabel()} {$this->day()}, {$this->shift->timeRange()}";
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->friendlyMail($notifiable)
            ->subject(($this->askedBy ? "{$this->askedBy->display_name} mengingatkan: " : 'Pengingat: ')."tugas {$this->when()}");

        if ($this->askedBy) {
            $mail->line("{$this->askedBy->display_name} minta kami mengingatkan Bapak.");
        }

        $role = $this->shift->backup_user_id === $notifiable->id
            ? "Bapak jadi cadangan menggantikan {$this->shift->assignedUser->display_name} untuk tugas"
            : 'Bapak kebagian tugas';

        $mail->line("Sekadar mengingatkan, {$role} **{$this->shift->session->getLabel()} {$this->day()}** ({$this->shift->date->translatedFormat('l, j F')}), jam {$this->shift->timeRange()}.")
            ->line('Yang dikerjakan:');

        foreach (Task::active()->get() as $task) {
            $mail->line("- {$task->name}".($task->is_required ? '' : ' (opsional)'));
        }

        return $mail
            ->line('🤲 Sebelum memberi pakan, mulai dengan membaca **Bismillah**.')
            ->line('🌱 Setelah selesai, ucapkan **Alhamdulillah** sebagai tanda syukur.')
            ->line('Kalau sudah selesai, jangan lupa isi laporan tugas dan jumlah telurnya ya.')
            ->action('Buka jadwal', ShiftResource::getUrl('index'));
    }

    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title(($this->askedBy ? "{$this->askedBy->display_name} mengingatkan: " : 'Pengingat: ')."tugas {$this->when()}")
            ->body('Mulai dengan Bismillah, tutup dengan Alhamdulillah.')
            ->icon('heroicon-o-bell-alert')
            ->actions([Action::make('open')->label('Buka jadwal')->url(ShiftResource::getUrl('index'))])
            ->getDatabaseMessage();
    }
}
