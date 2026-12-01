<?php

namespace Tests\Feature;

use App\Filament\Pages\WhatsNew;
use App\Filament\Widgets\WhatsNewBanner;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\UpdatesAnnounced;
use App\Services\Changelog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsNewTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        // The seeder already marked the admins as up to date with the real changelog; start these tests unread.
        User::query()->update(['changelog_seen_until' => null]);
        $this->travelTo('2026-12-05 08:00:00');
        $this->file = tempnam(sys_get_temp_dir(), 'changelog');
        config(['kebun.changelog_path' => $this->file]);
        $this->write([['2026-12-03 12:00', 'Catatan pakan ayam', ['Admin mencatat pembelian.', 'Kg dan harga untuk admin.'], 'Buka Feed | /admin/feed-purchases'], ['2026-12-04 09:00', 'Daftar pembaruan', ['Banner di Dashboard.'], null]]);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    /** @param  array<int, array{0: string, 1: string, 2: array<int, string>, 3: ?string}>  $entries */
    private function write(array $entries): void
    {
        $text = "# Pembaruan\n\n    ## 2020-01-01 00:00 Contoh di dalam kode\n    - tidak dibaca\n\n";
        foreach ($entries as [$at, $title, $points, $link]) {
            $text .= "## {$at} {$title}\n".($link ? "Link: {$link}\n" : '').collect($points)->map(fn ($p) => "- {$p}\n")->join('')."\n";
        }
        file_put_contents($this->file, $text);
    }

    private function user(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    public function test_the_file_is_read_newest_first_with_points_and_link_and_ignores_the_indented_example(): void
    {
        $entries = Changelog::entries();

        $this->assertSame(['Daftar pembaruan', 'Catatan pakan ayam'], $entries->pluck('title')->all());
        $this->assertSame('2026-12-03 12:00', $entries[1]['at']->format('Y-m-d H:i'));
        $this->assertSame(['Admin mencatat pembelian.', 'Kg dan harga untuk admin.'], $entries[1]['points']);
        $this->assertSame(url('/admin/feed-purchases'), $entries[1]['link']['url']);
        $this->assertSame('Buka Feed', $entries[1]['link']['label']);
        $this->assertNull($entries[0]['link']);
    }

    public function test_the_real_changelog_is_well_formed(): void
    {
        config(['kebun.changelog_path' => resource_path('changelog.md')]);

        $entries = Changelog::entries();
        $this->assertGreaterThanOrEqual(5, $entries->count());
        $entries->each(fn (array $e) => $this->assertNotEmpty($e['points'], $e['title']));
    }

    public function test_only_admins_see_the_banner_and_the_page(): void
    {
        $this->actingAs($this->user('Zul'));
        $this->assertTrue(WhatsNewBanner::canView());
        Livewire::test(WhatsNewBanner::class)->assertSeeText('2 app updates')->assertSeeText('Daftar pembaruan, Catatan pakan ayam');

        $this->actingAs($this->user('Awan'));
        $this->assertFalse(WhatsNewBanner::canView());
        $this->get(WhatsNew::getUrl())->assertForbidden();
    }

    public function test_opening_the_page_marks_everything_read_but_still_shows_what_was_new(): void
    {
        $zul = $this->user('Zul');
        $this->actingAs($zul);

        Livewire::test(WhatsNew::class)
            ->assertSeeText('Catatan pakan ayam')
            ->assertSeeText('Kg dan harga untuk admin.')
            ->assertSeeText('New');

        $this->assertCount(0, $zul->refresh()->unreadUpdates());
        $this->assertFalse(WhatsNewBanner::canView());

        // Next visit: still listed, no longer marked New.
        Livewire::test(WhatsNew::class)->assertSeeText('Catatan pakan ayam')->assertDontSeeText('New');
    }

    public function test_a_later_entry_brings_the_banner_back_for_just_that_entry(): void
    {
        $zul = $this->user('Zul');
        $this->actingAs($zul);
        Livewire::test(WhatsNew::class);

        $this->write([['2026-12-03 12:00', 'Catatan pakan ayam', ['x'], null], ['2026-12-04 09:00', 'Daftar pembaruan', ['x'], null], ['2026-12-05 10:00', 'Baru lagi', ['x'], null]]);

        $this->assertSame(['Baru lagi'], $zul->refresh()->unreadUpdates()->pluck('title')->all());
        Livewire::test(WhatsNewBanner::class)->assertSeeText('The app was updated');
    }

    public function test_an_entry_dated_ahead_of_the_clock_is_read_too(): void
    {
        $this->write([['2026-12-20 10:00', 'Dari masa depan', ['x'], null]]);
        $zul = $this->user('Zul');

        $zul->markUpdatesRead();

        $this->assertCount(0, $zul->refresh()->unreadUpdates());
    }

    public function test_a_new_admin_does_not_get_the_old_history(): void
    {
        $awan = $this->user('Awan');
        $this->assertCount(0, $awan->unreadUpdates()->when(! $awan->isAdmin(), fn ($c) => collect()), 'a member is shown nothing');

        $awan->setAdmin(true);
        $this->assertCount(0, $awan->refresh()->unreadUpdates());

        $this->write([['2026-12-05 10:00', 'Baru lagi', ['x'], null], ['2026-12-03 12:00', 'Catatan pakan ayam', ['x'], null]]);
        $this->assertSame(['Baru lagi'], $awan->refresh()->unreadUpdates()->pluck('title')->all());
    }

    public function test_the_announce_command_sends_one_bell_notification_per_admin_once(): void
    {
        Notification::fake();

        $this->artisan('updates:announce')->assertSuccessful();

        foreach (['Zul', 'Muflih'] as $admin) {
            Notification::assertSentTo($this->user($admin), UpdatesAnnounced::class, fn ($n, array $channels) => $n->entries->count() === 2 && $channels === ['database']);
        }
        Notification::assertNotSentTo($this->user('Awan'), UpdatesAnnounced::class);
        Notification::assertCount(2);

        $this->artisan('updates:announce')->assertSuccessful();
        Notification::assertCount(2);
    }

    public function test_the_announce_command_only_announces_entries_added_since_the_last_run(): void
    {
        Notification::fake();
        $this->artisan('updates:announce');
        $this->write([['2026-12-03 12:00', 'Catatan pakan ayam', ['x'], null], ['2026-12-04 09:00', 'Daftar pembaruan', ['x'], null], ['2026-12-05 10:00', 'Baru lagi', ['x'], null]]);

        $this->artisan('updates:announce')->assertSuccessful();

        Notification::assertSentTo($this->user('Zul'), UpdatesAnnounced::class, fn ($n) => $n->entries->pluck('title')->all() === ['Baru lagi']);
        $this->assertNotNull(Setting::get('changelog.announced_until'));
    }

    public function test_the_bell_text_is_indonesian_and_opens_the_page(): void
    {
        $this->artisan('updates:announce');

        $data = $this->user('Zul')->notifications()->sole()->data;

        $this->assertSame('2 pembaruan baru di aplikasi', $data['title']);
        $this->assertSame('Daftar pembaruan, Catatan pakan ayam', $data['body']);
        $this->assertSame(WhatsNew::getUrl(), $data['actions'][0]['url']);
    }

    public function test_nothing_is_announced_when_there_are_no_entries(): void
    {
        file_put_contents($this->file, "# Kosong\n");
        Notification::fake();

        $this->artisan('updates:announce')->assertSuccessful();

        Notification::assertNothingSent();
    }
}
