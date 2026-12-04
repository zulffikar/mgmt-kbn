<?php

namespace Tests\Feature;

use App\Filament\Resources\EggDistributions\Pages\CreateEggDistribution;
use App\Filament\Resources\EggDistributions\Pages\EditEggDistribution;
use App\Filament\Resources\EggDistributions\Pages\ListEggDistributions;
use App\Models\EggBatch;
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

    public function test_a_family_gets_one_record_per_batch_but_can_be_recorded_again_in_the_next_batch(): void
    {
        $this->actingAs($this->admin);
        $dito = $this->family('Dito')->id;
        $record = fn (int $eggs) => Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => '2026-11-22', 'user_id' => $dito, 'quantity' => $eggs])
            ->call('create');

        $record(5)->assertHasNoFormErrors();
        $record(6)->assertHasFormErrors(['user_id']);
        $this->assertSame(5, EggDistribution::where('user_id', $dito)->sum('quantity'));

        // Editing the record itself is not a duplicate; another family in the same batch is fine.
        Livewire::test(EditEggDistribution::class, ['record' => EggDistribution::sole()->id])
            ->fillForm(['quantity' => 7])->call('save')->assertHasNoFormErrors();
        Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => '2026-11-22', 'user_id' => $this->family('Awan')->id, 'quantity' => 3])
            ->call('create')->assertHasNoFormErrors();

        EggBatch::startNext('2026-11-22');
        Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => '2026-11-22', 'user_id' => $dito, 'quantity' => 4, 'egg_batch_id' => EggBatch::current()->id])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame(11, EggDistribution::where('user_id', $dito)->sum('quantity'));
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
