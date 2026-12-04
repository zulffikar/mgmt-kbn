<?php

namespace App\Console\Commands;

use App\Models\Shift;
use App\Notifications\ShiftReminder;
use Illuminate\Console\Command;

class SendShiftReminders extends Command
{
    protected $signature = 'shifts:remind';

    protected $description = 'Email and notify members whose shift is coming up (once per shift)';

    public function handle(): int
    {
        $sent = Shift::openForChanges()
            ->whereDate('date', '<=', today()->addDay())
            ->whereNull('reminded_at')
            ->with(['assignedUser', 'backupUser'])
            ->get()
            ->filter(fn (Shift $shift) => ! $shift->hasStarted() && now()->gte($shift->remindAt()))
            ->each(function (Shift $shift) {
                // The backup is reminded as well as the assigned member (who may be away, or may still do it).
                collect([$shift->assignedUser, $shift->backupUser])->filter()->each->notify(new ShiftReminder($shift));
                // Not through update(): reassigning clears this, saving it must not log activity noise.
                $shift->newQuery()->whereKey($shift->id)->update(['reminded_at' => now()]);
            })
            ->count();

        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }
}
