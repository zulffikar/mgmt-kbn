<?php

namespace Tests\Feature;

use App\Filament\Resources\EggDistributions\Pages\CreateEggDistribution;
use App\Filament\Resources\EggDistributions\Pages\ListEggDistributions;
use App\Filament\Widgets\EggBatches;
use App\Models\EggBatch;
use App\Models\EggDistribution;
use App\Models\Shift;
use App\Models\ShiftReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EggBatchTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 10:00:00');
    }

    private function user(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    private function stockUp(int $eggs): void
    {
        $zul = $this->user('Zul');
        Shift::first()->report()->create(['performed_by_id' => $zul->id, 'reported_by_id' => $zul->id, 'eggs_collected' => $eggs]);
    }

    private function give(User $user, int $eggs, EggBatch $batch): EggDistribution
    {
        return EggDistribution::create(['distributed_on' => '2026-12-01', 'user_id' => $user->id, 'egg_batch_id' => $batch->id, 'quantity' => $eggs, 'created_by_id' => $this->user('Zul')->id]);
    }

    public function test_the_setup_command_creates_earlier_batches_two_weeks_apart_and_files_existing_records(): void
    {
        $this->stockUp(50);
        $loose = EggDistribution::create(['distributed_on' => '2026-11-28', 'user_id' => $this->user('Awan')->id, 'quantity' => 6, 'created_by_id' => $this->user('Zul')->id]);

        $this->artisan('eggs:setup-batches', ['--current' => 8, '--started' => '2026-12-01'])->assertSuccessful();

        $this->assertSame(8, EggBatch::count());
        $this->assertSame('2026-11-17', EggBatch::where('number', 7)->value('started_on')->toDateString());
        $this->assertSame('2026-08-25', EggBatch::where('number', 1)->value('started_on')->toDateString());
        $this->assertTrue(EggBatch::where('number', 7)->first()->is_archive);
        $running = EggBatch::where('number', 8)->first();
        $this->assertFalse($running->is_archive);
        $this->assertSame('2026-12-01', $running->started_on->toDateString());
        $this->assertSame($running->id, $loose->refresh()->egg_batch_id);
        $this->assertSame(8, EggBatch::current()->number);
    }

    public function test_running_the_setup_command_again_changes_nothing(): void
    {
        $this->artisan('eggs:setup-batches', ['--current' => 3, '--started' => '2026-12-01'])->assertSuccessful();
        $before = EggBatch::orderBy('number')->get(['number', 'started_on'])->toArray();

        $this->artisan('eggs:setup-batches', ['--current' => 3, '--started' => '2027-02-01'])->assertSuccessful();

        $this->assertSame($before, EggBatch::orderBy('number')->get(['number', 'started_on'])->toArray());
    }

    public function test_the_setup_command_refuses_nonsense(): void
    {
        $this->artisan('eggs:setup-batches')->assertFailed();
        $this->artisan('eggs:setup-batches', ['--current' => 2, '--started' => 'tomorrow'])->assertFailed();
        $this->assertSame(0, EggBatch::count());
    }

    public function test_the_widget_lists_every_member_including_the_admin_without_shifts(): void
    {
        $this->artisan('eggs:setup-batches', ['--current' => 2, '--started' => '2026-12-01']);
        $batch = EggBatch::current();
        $this->give($this->user('Awan'), 4, $batch);
        $this->give($this->user('Awan'), 2, $batch);
        $this->give($this->user('Muflih'), 5, $batch);
        $this->actingAs($this->user('Hernu')); // a plain member

        Livewire::test(EggBatches::class)
            ->assertSeeText('Batch 2 · running')
            ->assertSeeText('2 of 11 received') // 11 members: ten families and the admin Muflih
            ->assertSeeText('Pak Muflih')
            ->assertSeeText('6 eggs') // Awan got two records in this batch
            ->assertSeeText('Not yet')
            ->assertSeeText('Batch 1')
            ->assertSeeText('earlier round · all received');
        Livewire::test(ListEggDistributions::class)->assertSeeLivewire(EggBatches::class);
    }

    public function test_an_inactive_member_who_received_eggs_still_shows_in_that_batch(): void
    {
        $batch = EggBatch::currentOrStart();
        $this->give($this->user('Dito'), 3, $batch);
        $this->user('Dito')->update(['is_active' => false]);
        $this->actingAs($this->user('Awan'));

        Livewire::test(EggBatches::class)->assertSeeText('Pak Dito')->assertSeeText('1 of 11 received');
    }

    public function test_an_admin_starts_the_next_batch_and_a_member_cannot(): void
    {
        $this->artisan('eggs:setup-batches', ['--current' => 8, '--started' => '2026-11-20']);

        $this->actingAs($this->user('Awan'));
        Livewire::test(ListEggDistributions::class)->assertActionHidden('startBatch');

        $this->actingAs($this->user('Zul'));
        Livewire::test(ListEggDistributions::class)
            ->assertActionVisible('startBatch')
            ->callAction('startBatch', ['started_on' => '2026-12-01', 'note' => 'December round'])
            ->assertHasNoActionErrors();

        $nine = EggBatch::current();
        $this->assertSame(9, $nine->number);
        $this->assertSame('2026-12-01', $nine->started_on->toDateString());
        $this->assertSame('December round', $nine->note);
    }

    public function test_new_records_go_to_the_running_batch_by_default_and_the_first_batch_starts_itself(): void
    {
        $this->stockUp(20);
        $this->actingAs($this->user('Zul'));
        $dito = $this->user('Dito');

        // No batch exists yet: recording eggs starts batch 1 today.
        Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => '2026-12-01', 'user_id' => $dito->id, 'quantity' => 3])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame(1, EggBatch::sole()->number);
        $this->assertSame(EggBatch::sole()->id, EggDistribution::sole()->egg_batch_id);

        // With a running batch, the form offers it as the default.
        EggBatch::startNext('2026-12-01');
        Livewire::test(CreateEggDistribution::class)
            ->assertFormSet(['egg_batch_id' => EggBatch::current()->id])
            ->fillForm(['user_id' => $this->user('Awan')->id, 'quantity' => 2])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame(2, EggDistribution::latest('id')->first()->batch->number);
    }

    public function test_batches_do_not_change_the_stock(): void
    {
        $this->stockUp(30);
        $this->artisan('eggs:setup-batches', ['--current' => 8, '--started' => '2026-12-01']);
        $this->assertSame(30, EggDistribution::stock());

        $this->give($this->user('Awan'), 4, EggBatch::current());
        $this->assertSame(26, EggDistribution::stock());
        $this->assertSame(1, ShiftReport::count());
    }
}
