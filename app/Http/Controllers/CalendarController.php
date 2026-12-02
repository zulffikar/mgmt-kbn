<?php

namespace App\Http\Controllers;

use App\Models\ScheduleMonth;
use App\Services\ShiftCalendar;
use Illuminate\Http\Response;

/** Downloads the signed-in member's shifts of one month as a calendar file (.ics). */
class CalendarController extends Controller
{
    public function month(ScheduleMonth $month): Response
    {
        $user = auth()->user();
        abort_if(ShiftCalendar::shiftsFor($user, $month)->isEmpty(), 404);

        return response(ShiftCalendar::ics($user, $month), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.ShiftCalendar::filename($month).'"',
        ]);
    }
}
