<?php

namespace Tests\Feature;

use App\Filament\Resources\EggDistributions\Pages\CreateEggDistribution;
use App\Filament\Resources\EggDistributions\Pages\EditEggDistribution;
use App\Filament\Resources\EggDistributions\Pages\ListEggDistributions;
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

    public function test_the_form_starts_with_an_equal_split_and_the_remainder_stays_in_stock(): void
    {
        $this->actingAs($this->admin);

        $items = Livewire::test(CreateEggDistribution::class)->get('data.items');
        $this->assertCount(10, $items);
        $this->assertSame([2], collect($items)->pluck('quantity')->unique()->values()->all());

        Livewire::test(CreateEggDistribution::class)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(5, EggDistribution::stock());
        $this->assertSame($this->admin->id, EggDistribution::first()->created_by_id);
    }

    public function test_a_distribution_cannot_exceed_the_stock(): void
    {
        $this->actingAs($this->admin);
        $members = User::orderBy('name')->take(2)->pluck('id');

        Livewire::test(CreateEggDistribution::class)
            ->set('data.items', [
                'a' => ['user_id' => $members[0], 'quantity' => 20],
                'b' => ['user_id' => $members[1], 'quantity' => 6],
            ])
            ->call('create')
            ->assertHasFormErrors(['items']);

        $this->assertSame(0, EggDistribution::count());
    }

    public function test_editing_a_distribution_counts_its_own_eggs_as_available(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(CreateEggDistribution::class)->call('create')->assertHasNoFormErrors();
        $distribution = EggDistribution::first();

        // 20 given out, 5 in stock: one family may get all 25 on edit, but not 26.
        $component = Livewire::test(EditEggDistribution::class, ['record' => $distribution->getRouteKey()]);
        $key = array_key_first($component->get('data.items'));

        $component->set('data.items', [$key => ['user_id' => $this->admin->id, 'quantity' => 26]])
            ->call('save')
            ->assertHasFormErrors(['items']);

        $component->set('data.items', [$key => ['user_id' => $this->admin->id, 'quantity' => 25]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(0, EggDistribution::stock());
    }

    public function test_members_can_see_distributions_but_not_create_them(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(CreateEggDistribution::class)->call('create');

        $awan = User::where('name', 'Awan')->firstOrFail();
        $this->actingAs($awan);

        Livewire::test(ListEggDistributions::class)->assertCountTableRecords(1);
        $this->get(CreateEggDistribution::getUrl())->assertForbidden();
    }
}
