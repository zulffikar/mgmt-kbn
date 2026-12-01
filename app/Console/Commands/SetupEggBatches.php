<?php

namespace App\Console\Commands;

use App\Models\EggBatch;
use App\Models\EggDistribution;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * One-time setup for an installation that already hands out eggs in rounds: creates the earlier
 * rounds (archive batches, dated at a fixed interval before the running one), the running batch,
 * and puts every distribution that has no batch yet into the running batch.
 * Running it again changes nothing that already exists.
 */
class SetupEggBatches extends Command
{
    protected $signature = 'eggs:setup-batches
        {--current= : Number of the batch that is running now (required), for example 8}
        {--started= : Date the running batch started, Y-m-d (default: today)}
        {--interval=14 : Days between the earlier batches}';

    protected $description = 'Create the earlier egg batches and the running one, and file existing distributions under it';

    public function handle(): int
    {
        $current = (int) $this->option('current');
        $interval = (int) $this->option('interval');

        if ($current < 1 || $interval < 1) {
            $this->error('Give --current (the running batch number, 1 or more) and an --interval of at least 1 day.');

            return self::FAILURE;
        }

        try {
            $started = $this->option('started') ? Carbon::createFromFormat('Y-m-d', (string) $this->option('started'))->startOfDay() : today();
        } catch (\Throwable) {
            $this->error('--started must be a date like 2026-12-01.');

            return self::FAILURE;
        }

        $created = [];
        for ($number = 1; $number <= $current; $number++) {
            $isCurrent = $number === $current;
            $batch = EggBatch::firstOrCreate(['number' => $number], [
                'started_on' => $started->copy()->subDays(($current - $number) * $interval),
                'is_archive' => ! $isCurrent,
            ]);
            if ($batch->wasRecentlyCreated) {
                $created[] = "Batch {$number} ({$batch->started_on->toDateString()}".($isCurrent ? ', running' : ', earlier').')';
            }
        }

        $moved = EggDistribution::whereNull('egg_batch_id')->update(['egg_batch_id' => EggBatch::where('number', $current)->value('id')]);

        $this->info($created ? 'Created: '.implode('; ', $created).'.' : 'All batches up to '.$current.' already exist.');
        $this->info("{$moved} distribution(s) without a batch filed under batch {$current}.");

        return self::SUCCESS;
    }
}
