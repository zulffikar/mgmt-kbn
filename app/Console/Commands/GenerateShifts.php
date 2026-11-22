<?php

namespace App\Console\Commands;

use App\Models\ScheduleMonth;
use App\Services\ScheduleGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use RuntimeException;

class GenerateShifts extends Command
{
    protected $signature = 'shifts:generate
        {month? : Month to generate as YYYY-MM (default: next month)}
        {--force : Regenerate the month if a draft already exists}';

    protected $description = 'Generate a month\'s shift schedule as a draft for admins to review and publish';

    public function handle(ScheduleGenerator $generator): int
    {
        $month = $this->argument('month')
            ? Carbon::createFromFormat('Y-m-d', $this->argument('month').'-01')->startOfDay()
            : now()->addMonthNoOverflow()->startOfMonth();

        if (! $this->option('force') && ScheduleMonth::whereDate('month', $month)->exists()) {
            $this->info($month->format('F Y').' already has a schedule; nothing to do.');

            return self::SUCCESS;
        }

        try {
            $schedule = $generator->generate($month);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Generated {$schedule->shifts()->count()} shifts for {$month->format('F Y')} as a draft.");

        return self::SUCCESS;
    }
}
