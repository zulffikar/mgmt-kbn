<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSettings;
use App\Filament\Resources\EggDistributions\Pages\CreateEggDistribution;
use App\Filament\Resources\EggDistributions\Pages\ListEggDistributions;
use App\Filament\Widgets\EggBatches;
use App\Models\EggBatch;
use App\Models\EggDistribution;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\EggsReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** The admin taps a member in the batch list to record eggs, skip them, or change the record. */
class EggBatchTapTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private EggBatch $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-22 17:00:00');
        Shift::orderBy('id')->first()->report()->create(['performed_by_id' => $this->user('Zul')->id, 'reported_by_id' => $this->user('Zul')->id, 'eggs_collected' => 20]);
        $this->batch = EggBatch::create(['number' => 9, 'started_on' => '2026-11-20']);
        Notification::fake();
        $this->actingAs($this->user('Zul'));
    }

    private function user(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    private function tap(string $family, array $data, ?EggBatch $batch = null)
    {
        return Livewire::test(EggBatches::class)->callAction('giveEggs', $data + ['distributed_on' => '2026-11-22'], ['batch' => ($batch ?? $this->batch)->id, 'user' => $this->user($family)->id]);
    }

    public function test_tapping_a_member_records_their_eggs_in_that_batch_and_tells_them(): void
    {
        $this->tap('Awan', ['quantity' => 6, 'notes' => 'Weekly']);

        $record = EggDistribution::sole();
        $this->assertSame([$this->user('Awan')->id, $this->batch->id, 6, 'Weekly', $this->user('Zul')->id], [$record->user_id, $record->egg_batch_id, $record->quantity, $record->notes, $record->created_by_id]);
        $this->assertSame(14, EggDistribution::stock());
        Notification::assertSentTo($this->user('Awan'), EggsReceived::class);
    }

    public function test_skipping_saves_zero_eggs_and_tells_nobody(): void
    {
        $this->tap('Achan', ['skip' => true, 'notes' => 'Out of town']);

        $this->assertSame(0, EggDistribution::sole()->quantity);
        Notification::assertNothingSent();
        Livewire::test(EggBatches::class)->assertSeeText('Skipped');
    }

    public function test_tapping_again_changes_the_same_record_and_only_a_new_arrival_notifies(): void
    {
        $this->tap('Dito', ['skip' => true]);
        $this->tap('Dito', ['skip' => false, 'quantity' => 5]);      // skip to eggs: the family hears about it
        $this->tap('Dito', ['skip' => false, 'quantity' => 7]);      // a correction: no second message

        $this->assertSame(1, EggDistribution::count());
        $this->assertSame(7, EggDistribution::sole()->quantity);
        Notification::assertSentToTimes($this->user('Dito'), EggsReceived::class, 1);
        $this->assertSame(13, EggDistribution::stock());
    }

    public function test_the_form_opens_with_what_is_recorded(): void
    {
        EggDistribution::create(['distributed_on' => '2026-11-21', 'user_id' => $this->user('Dito')->id, 'egg_batch_id' => $this->batch->id, 'quantity' => 4, 'notes' => 'Hello', 'created_by_id' => 1]);

        Livewire::test(EggBatches::class)
            ->mountAction('giveEggs', ['batch' => $this->batch->id, 'user' => $this->user('Dito')->id])
            ->assertActionDataSet(['quantity' => 4, 'notes' => 'Hello', 'skip' => false]);
    }

    public function test_the_stock_limit_and_a_missing_amount_are_refused(): void
    {
        $this->tap('Awan', ['quantity' => 21])->assertHasErrors(['mountedActions.0.data.quantity']);
        $this->tap('Awan', ['quantity' => null])->assertHasErrors(['mountedActions.0.data.quantity']);
        $this->tap('Awan', ['quantity' => 20]); // the whole stock is fine
        $this->assertSame(1, EggDistribution::count());
    }

    public function test_a_record_can_be_removed_and_the_eggs_return_to_the_stock(): void
    {
        $this->tap('Awan', ['quantity' => 6]);

        Livewire::test(EggBatches::class)
            ->mountAction('giveEggs', ['batch' => $this->batch->id, 'user' => $this->user('Awan')->id])
            ->callMountedAction();
        $this->assertSame(1, EggDistribution::count()); // saving without changes keeps it

        Livewire::test(EggBatches::class)
            ->mountAction('giveEggs', ['batch' => $this->batch->id, 'user' => $this->user('Awan')->id])
            ->mountAction('removeEggs', ['batch' => $this->batch->id, 'user' => $this->user('Awan')->id], [])
            ->callMountedAction();

        $this->assertSame(0, EggDistribution::count());
        $this->assertSame(20, EggDistribution::stock());
    }

    public function test_members_see_the_list_but_cannot_tap_and_an_archive_batch_is_refused(): void
    {
        $this->actingAs($this->user('Awan'));
        Livewire::test(EggBatches::class)
            ->assertDontSeeText('Tap to fill')
            ->assertActionHidden('giveEggs');
        try {
            $this->tap('Dito', ['quantity' => 3]);
        } catch (\Throwable) {
        }
        $this->assertSame(0, EggDistribution::count(), 'a member cannot record eggs');

        $this->actingAs($this->user('Zul'));
        Livewire::test(EggBatches::class)->assertSeeText('Tap to fill');
        $archive = EggBatch::create(['number' => 1, 'started_on' => '2026-01-01', 'is_archive' => true]);
        try {
            $this->tap('Awan', ['quantity' => 1], $archive);
        } catch (\Throwable) {
        }
        $this->assertSame(0, EggDistribution::count(), 'an archive batch takes no records');
    }

    public function test_the_eggs_page_no_longer_lists_the_history_but_keeps_the_batches_and_the_buttons(): void
    {
        EggDistribution::create(['distributed_on' => '2026-11-21', 'user_id' => $this->user('Dito')->id, 'egg_batch_id' => $this->batch->id, 'quantity' => 4, 'notes' => 'NOTE-IN-HISTORY', 'created_by_id' => 1]);

        Livewire::test(ListEggDistributions::class)
            ->assertDontSee('NOTE-IN-HISTORY')
            ->assertSeeLivewire(EggBatches::class)
            ->assertActionVisible('create')
            ->assertActionVisible('export');
    }

    public function test_the_number_of_eggs_starts_at_six_and_follows_the_setting(): void
    {
        $open = fn (string $family) => Livewire::test(EggBatches::class)
            ->mountAction('giveEggs', ['batch' => $this->batch->id, 'user' => $this->user($family)->id]);

        $open('Awan')->assertActionDataSet(['quantity' => 6]);
        Livewire::test(CreateEggDistribution::class)->assertFormSet(['quantity' => 6]);

        Livewire::test(ManageSettings::class)->assertFormSet(['egg_default_quantity' => 6])
            ->fillForm(['egg_default_quantity' => 8])->call('save')->assertHasNoFormErrors();

        $open('Awan')->assertActionDataSet(['quantity' => 8]);
        Livewire::test(CreateEggDistribution::class)->assertFormSet(['quantity' => 8]);

        // A saved record keeps its own number; a skipped family starts from the default again.
        $this->tap('Dito', ['quantity' => 3]);
        $this->tap('Achan', ['skip' => true]);
        $open('Dito')->assertActionDataSet(['quantity' => 3]);
        $open('Achan')->assertActionDataSet(['quantity' => 8, 'skip' => true]);

        Livewire::test(ManageSettings::class)->fillForm(['egg_default_quantity' => 0])->call('save')->assertHasFormErrors(['egg_default_quantity']);
    }

    public function test_the_header_buttons_can_open_their_pop_ups_because_the_page_renders_the_action_modals(): void
    {
        // Without the table, nothing else on the page renders the modal container of the header actions.
        Livewire::test(ListEggDistributions::class)->assertSeeHtml('wire:partial="action-modals"');
    }
}
