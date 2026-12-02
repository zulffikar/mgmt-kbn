<?php

namespace App\Services;

use App\Enums\ScheduleStatus;
use App\Filament\Resources\Shifts\ShiftResource;
use App\Models\ScheduleMonth;
use App\Models\Shift;
use App\Models\Task;
use App\Models\User;

/**
 * Builds the .ics file a member downloads to put their shifts of one month in a phone calendar.
 * The file is a copy: a shift swapped later does not change a calendar that already imported it.
 */
class ShiftCalendar
{
    /** The member's shifts in a published month, in order; empty when there are none. */
    public static function shiftsFor(User $user, ScheduleMonth $month)
    {
        return $month->status === ScheduleStatus::Published
            ? $month->shifts()->where('assigned_user_id', $user->id)->chronological()->get()
            : collect();
    }

    public static function filename(ScheduleMonth $month): string
    {
        return 'jadwal-kebun-'.$month->month->format('Y-m').'.ics';
    }

    public static function ics(User $user, ScheduleMonth $month): string
    {
        $previous = app()->getLocale();
        app()->setLocale('id');

        try {
            $tasks = Task::active()->pluck('name')->join(', ');
            $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Kebun Komunal//Jadwal//ID', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH'];

            foreach (self::shiftsFor($user, $month) as $shift) {
                $lines = [...$lines, ...self::event($shift, $tasks)];
            }

            $lines[] = 'END:VCALENDAR';

            return collect($lines)->map(fn (string $line) => self::fold($line))->join("\r\n")."\r\n";
        } finally {
            app()->setLocale($previous);
        }
    }

    /** @return array<int, string> */
    private static function event(Shift $shift, string $tasks): array
    {
        $utc = fn ($time) => $time->copy()->utc()->format('Ymd\THis\Z');

        return [
            'BEGIN:VEVENT',
            "UID:shift-{$shift->id}@kebunkomunal",
            'DTSTAMP:'.$utc(now()),
            'DTSTART:'.$utc($shift->startsAt()),
            'DTEND:'.$utc($shift->endsAt()),
            'SUMMARY:'.self::escape('Kebun Komunal: '.$shift->session->getLabel()),
            'DESCRIPTION:'.self::escape("Tugas: {$tasks}.\nIsi laporan shift di aplikasi: ".ShiftResource::getUrl('index')),
            'LOCATION:Kandang Kebun Komunal',
            'BEGIN:VALARM',
            'ACTION:DISPLAY',
            'DESCRIPTION:Giliran tugas kebun dimulai 1 jam lagi',
            'TRIGGER:-PT1H',
            'END:VALARM',
            'END:VEVENT',
        ];
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $text);
    }

    /** Lines are at most 75 bytes; a longer one continues on the next line after a space. Never splits a character. */
    private static function fold(string $line): string
    {
        $out = '';
        $length = 0;
        foreach (mb_str_split($line) as $char) {
            $bytes = strlen($char);
            if ($length + $bytes > 75) {
                $out .= "\r\n ";
                $length = 1;
            }
            $out .= $char;
            $length += $bytes;
        }

        return $out;
    }
}
