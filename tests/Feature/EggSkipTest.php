<?php

namespace Tests\Feature;

use App\Filament\Resources\EggDistributions\Pages\CreateEggDistribution;
use App\Filament\Resources\EggDistributions\Pages\EditEggDistribution;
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

/** A family can be skipped in a batch (away, not receiving): it is saved with 0 eggs and shown as "Skipped". */
class EggSkipTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-22 17:00:00');
        Shift::orderBy('id')->first()->report()->create(['performed_by_id' => $this->user('Zul')->id, 'reported_by_id' => $this->user('Zul')->id, 'eggs_collected' => 20]);
        EggBatch::create(['number' => 9, 'started_on' => '2026-11-20']);
        Notification::fake();
        $this->actingAs($this->user('Zul'));
    }

    private function user(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    private function give(string $family, int $eggs): void
    {
        EggDistribution::create(['distributed_on' => '2026-11-22', 'user_id' => $this->user($family)->id, 'egg_batch_id' => EggBatch::current()->id, 'quantity' => $eggs, 'created_by_id' => $this->user('Zul')->id]);
    }

    public function test_skipping_a_family_saves_zero_eggs_with_the_reason_and_tells_nobody(): void
    {
        Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => '2026-11-22', 'user_id' => $this->user('Achan')->id, 'skip' => true, 'notes' => 'In another town'])
            ->call('create')
            ->assertHasNoFormErrors();

        $record = EggDistribution::sole();
        $this->assertSame(0, $record->quantity);
        $this->assertTrue($record->isSkipped());
        $this->assertSame('In another town', $record->notes);
        $this->assertSame(EggBatch::current()->id, $record->egg_batch_id);
        $this->assertSame(20, EggDistribution::stock(), 'the stock does not change');
        Notification::assertNothingSent();
    }

    public function test_without_the_switch_zero_eggs_is_still_refused_and_a_real_family_is_still_told(): void
    {
        Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => '2026-11-22', 'user_id' => $this->user('Achan')->id, 'quantity' => 0])
            ->call('create')
            ->assertHasFormErrors(['quantity']);
        $this->assertSame(0, EggDistribution::count());

        Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => '2026-11-22', 'user_id' => $this->user('Achan')->id, 'quantity' => 4])
            ->call('create')
            ->assertHasNoFormErrors();
        Notification::assertSentTo($this->user('Achan'), EggsReceived::class);
    }

    public function test_the_batch_list_tells_skipped_from_not_yet_and_counts_them(): void
    {
        $this->give('Awan', 6);
        $this->give('Achan', 0);

        $roster = EggBatch::current()->roster()->keyBy(fn ($row) => $row['user']->name);
        $this->assertTrue($roster['Awan']['received']);
        $this->assertFalse($roster['Awan']['skipped']);
        $this->assertFalse($roster['Achan']['received']);
        $this->assertTrue($roster['Achan']['skipped']);
        $this->assertFalse($roster['Dito']['received'] || $roster['Dito']['skipped'], 'no record is still "not yet"');

        Livewire::test(EggBatches::class)->assertSeeText('1 of 11 received')->assertSeeText('1 skipped')->assertSeeText('Skipped');
    }

    public function test_a_family_that_got_eggs_and_was_later_skipped_still_counts_as_received(): void
    {
        $this->give('Awan', 6);
        $this->give('Awan', 0);

        $row = EggBatch::current()->roster()->firstWhere(fn ($r) => $r['user']->name === 'Awan');
        $this->assertTrue($row['received']);
        $this->assertFalse($row['skipped']);
    }

    public function test_every_member_sees_skipped_in_the_list_and_an_admin_can_turn_a_skip_into_eggs(): void
    {
        $this->give('Achan', 0);
        $record = EggDistribution::sole();

        $this->actingAs($this->user('Awan'));
        Livewire::test(ListEggDistributions::class)->assertSeeText('Skipped')->assertDontSeeText('0 eggs');

        $this->actingAs($this->user('Zul'));
        Livewire::test(EditEggDistribution::class, ['record' => $record->id])
            ->assertFormSet(['skip' => true])
            ->fillForm(['skip' => false, 'quantity' => 5])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(5, $record->refresh()->quantity);

        Livewire::test(EditEggDistribution::class, ['record' => $record->id])
            ->assertFormSet(['skip' => false, 'quantity' => 5])
            ->fillForm(['skip' => true])
            ->call('save');
        $this->assertSame(0, $record->refresh()->quantity);
    }
}
