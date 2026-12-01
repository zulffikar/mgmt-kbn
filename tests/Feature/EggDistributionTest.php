<?php

namespace Tests\Feature;

use App\Filament\Resources\EggDistributions\Pages\CreateEggDistribution;
use App\Filament\Resources\EggDistributions\Pages\EditEggDistribution;
use App\Filament\Resources\EggDistributions\Pages\ListEggDistributions;
use App\Filament\Widgets\EggRecipients;
use App\Models\EggDistribution;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EggDistributionTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-22 17:00:00');
        $this->admin = User::where('name', 'Zul')->firstOrFail();

        // 25 eggs collected over three shifts.
        foreach ([8, 9, 8] as $i => $eggs) {
            Shift::orderBy('id')->skip($i)->first()->report()->create([
                'performed_by_id' => $this->admin->id,
                'reported_by_id' => $this->admin->id,
                'eggs_collected' => $eggs,
            ]);
        }
    }

    private function family(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    public function test_an_admin_records_eggs_for_one_family_and_stock_goes_down(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => '2026-11-22', 'user_id' => $this->family('Awan')->id, 'quantity' => 7, 'notes' => 'Weekly share'])
            ->call('create')
            ->assertHasNoFormErrors();

        $record = EggDistribution::sole();
        $this->assertSame($this->family('Awan')->id, $record->user_id);
        $this->assertSame(7, $record->quantity);
        $this->assertSame('Weekly share', $record->notes);
        $this->assertSame($this->admin->id, $record->created_by_id);
        $this->assertSame(18, EggDistribution::stock());
    }

    public function test_a_family_can_receive_eggs_more_than_once(): void
    {
        $this->actingAs($this->admin);

        foreach ([5, 6] as $eggs) {
            Livewire::test(CreateEggDistribution::class)
                ->fillForm(['distributed_on' => '2026-11-22', 'user_id' => $this->family('Dito')->id, 'quantity' => $eggs])
                ->call('create')
                ->assertHasNoFormErrors();
        }

        $this->assertSame(11, EggDistribution::where('user_id', $this->family('Dito')->id)->sum('quantity'));
        $this->assertSame(14, EggDistribution::stock());
    }

    public function test_a_distribution_cannot_exceed_the_stock_and_the_whole_stock_is_allowed(): void
    {
        $this->actingAs($this->admin);
        $awan = $this->family('Awan')->id;

        Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => '2026-11-22', 'user_id' => $awan, 'quantity' => 26])
            ->call('create')
            ->assertHasFormErrors(['quantity']);
        $this->assertSame(0, EggDistribution::count());

        Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => '2026-11-22', 'user_id' => $awan, 'quantity' => 25])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame(0, EggDistribution::stock());
    }

    public function test_date_family_and_eggs_are_required_and_the_date_cannot_be_in_the_future(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => null, 'user_id' => null, 'quantity' => null])
            ->call('create')
            ->assertHasFormErrors(['distributed_on', 'user_id', 'quantity']);

        Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => '2026-11-23', 'user_id' => $this->family('Awan')->id, 'quantity' => 0])
            ->call('create')
            ->assertHasFormErrors(['distributed_on', 'quantity']);
    }

    public function test_editing_a_record_counts_its_own_eggs_as_available(): void
    {
        $this->actingAs($this->admin);
        $record = EggDistribution::create([
            'distributed_on' => '2026-11-22', 'user_id' => $this->family('Awan')->id, 'quantity' => 20, 'created_by_id' => $this->admin->id,
        ]); // 5 eggs left in stock

        // 25 is the 20 it holds plus the 5 in stock; 26 is one too many.
        Livewire::test(EditEggDistribution::class, ['record' => $record->getRouteKey()])
            ->fillForm(['quantity' => 26])->call('save')->assertHasFormErrors(['quantity']);

        Livewire::test(EditEggDistribution::class, ['record' => $record->getRouteKey()])
            ->fillForm(['quantity' => 25])->call('save')->assertHasNoFormErrors();

        $this->assertSame(0, EggDistribution::stock());
    }

    public function test_everyone_can_see_which_families_received_eggs_and_which_did_not(): void
    {
        $zul = User::where('name', 'Zul')->firstOrFail();
        $awan = User::where('name', 'Awan')->firstOrFail();
        foreach ([[$awan, 4, '2026-11-10'], [$awan, 3, '2026-11-20'], [$zul, 5, '2026-11-15']] as [$user, $qty, $on]) {
            EggDistribution::create(['distributed_on' => $on, 'user_id' => $user->id, 'quantity' => $qty, 'created_by_id' => $zul->id]);
        }
        $this->actingAs(User::where('name', 'Hernu')->firstOrFail());

        Livewire::test(EggRecipients::class)
            ->assertSeeTextInOrder(['Pak Achan', 'Nothing received yet']) // nothing received yet comes first
            ->assertSeeText('7 eggs')
            ->assertSeeText('Last: Fri, 20 Nov')
            ->assertSeeText('5 eggs')
            ->assertDontSeeText('Pak Muflih'); // an admin who is not on the duty schedule has no family
        Livewire::test(ListEggDistributions::class)->assertSeeLivewire(EggRecipients::class);
    }

    public function test_members_see_every_record_but_cannot_create_one(): void
    {
        EggDistribution::create(['distributed_on' => '2026-11-22', 'user_id' => $this->family('Dito')->id, 'quantity' => 4, 'created_by_id' => $this->admin->id]);
        EggDistribution::create(['distributed_on' => '2026-11-22', 'user_id' => $this->family('Awan')->id, 'quantity' => 3, 'created_by_id' => $this->admin->id]);

        $this->actingAs($this->family('Awan'));

        Livewire::test(ListEggDistributions::class)
            ->assertCountTableRecords(2)
            ->filterTable('mine')
            ->assertCountTableRecords(1);
        $this->get(CreateEggDistribution::getUrl())->assertForbidden();
    }
}
