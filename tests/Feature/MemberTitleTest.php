<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberTitleTest extends TestCase
{
    use RefreshDatabase;

    public function test_names_are_shown_with_the_configured_title_but_stored_as_typed(): void
    {
        $user = User::create(['name' => 'Zul', 'email' => 'z@example.org', 'password' => 'secret-pass-1']);

        $this->assertSame('Pak Zul', $user->display_name);
        $this->assertSame('Pak Zul', $user->getFilamentName());
        $this->assertSame('Zul', $user->refresh()->name);
    }

    public function test_a_name_that_already_has_the_title_gets_it_only_once(): void
    {
        $this->assertSame('Pak Awan', User::make(['name' => 'Pak Awan'])->display_name);
        $this->assertSame('Pak Pakar', User::make(['name' => 'Pakar'])->display_name, 'Only a whole word counts as a title');
    }

    public function test_the_title_can_be_changed_or_turned_off_in_config(): void
    {
        config(['kebun.member_title' => 'Bu']);
        $this->assertSame('Bu Siti', User::make(['name' => 'Siti'])->display_name);

        config(['kebun.member_title' => '']);
        $this->assertSame('Siti', User::make(['name' => 'Siti'])->display_name);
    }

    public function test_dropdowns_list_titled_names_in_alphabetical_order(): void
    {
        $ids = [];
        foreach (['Zzz Second', 'Aaa First'] as $name) {
            $ids[$name] = User::create(['name' => $name, 'email' => str_replace(' ', '', strtolower($name)).'@example.org', 'password' => 'secret-pass-1'])->id;
        }

        $options = User::options();

        $this->assertSame('Pak Aaa First', $options[$ids['Aaa First']]);
        $this->assertSame('Pak Zzz Second', $options[$ids['Zzz Second']]);
        $keys = $options->keys()->all();
        $this->assertLessThan(array_search($ids['Zzz Second'], $keys), array_search($ids['Aaa First'], $keys));
    }
}
