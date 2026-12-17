<?php

namespace Tests\Feature;

use App\Filament\Pages\Backups;
use App\Models\User;
use Illuminate\Foundation\Console\QueuedCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class BackupsPageTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-22 17:00:00');
        Storage::fake('local');
        $this->dir = config('backup.backup.name');

        Storage::disk('local')->put("{$this->dir}/2026-11-21-01-30-00.zip", 'older backup');
        touch(Storage::disk('local')->path("{$this->dir}/2026-11-21-01-30-00.zip"), now()->subDay()->timestamp);
        Storage::disk('local')->put("{$this->dir}/2026-11-22-01-30-00.zip", 'newer backup content');
        touch(Storage::disk('local')->path("{$this->dir}/2026-11-22-01-30-00.zip"), Carbon::parse('2026-11-22 01:30', 'Asia/Jakarta')->timestamp);
        Storage::disk('local')->put('secret.zip', 'outside the backup folder');
        Storage::disk('local')->put("{$this->dir}/notes.txt", 'not a backup');
    }

    private function user(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    public function test_admins_see_the_backups_newest_first_and_only_zip_files_in_the_backup_folder(): void
    {
        $this->actingAs($this->user('Zul'));

        $backups = Livewire::test(Backups::class)->instance()->getBackups();

        $this->assertSame(['2026-11-22-01-30-00.zip', '2026-11-21-01-30-00.zip'], array_column($backups, 'file'));
        $this->assertSame('01:30', $backups[0]['made']->format('H:i'), 'Times are shown in the app time zone, not UTC');
    }

    public function test_admins_download_a_listed_backup_but_not_other_files(): void
    {
        $this->actingAs($this->user('Zul'));

        Livewire::test(Backups::class)
            ->call('download', '2026-11-22-01-30-00.zip')
            ->assertFileDownloaded('2026-11-22-01-30-00.zip', 'newer backup content');

        foreach (['../secret.zip', 'notes.txt', '..%2Fsecret.zip', 'missing.zip'] as $file) {
            Livewire::test(Backups::class)->call('download', $file)->assertNotFound();
        }
    }

    public function test_back_up_now_queues_a_backup_run(): void
    {
        Queue::fake();
        $this->actingAs($this->user('Zul'));

        Livewire::test(Backups::class)->callAction('backup')->assertNotified('Backup started');

        Queue::assertPushed(QueuedCommand::class);
    }

    public function test_members_cannot_open_or_use_the_page(): void
    {
        $this->actingAs($this->user('Awan'));

        $this->get(Backups::getUrl())->assertForbidden();
        Livewire::test(Backups::class)->assertForbidden();
    }

    public function test_an_unreadable_backup_folder_shows_a_message_instead_of_an_error_page(): void
    {
        $this->actingAs($this->user('Zul'));
        $folder = Storage::disk('local')->path($this->dir);
        chmod($folder, 0);

        try {
            $this->get(Backups::getUrl())->assertOk()->assertSee('cannot be read by the web server');
        } finally {
            chmod($folder, 0775);
        }
    }

    public function test_new_backup_folders_are_readable_by_the_shared_group(): void
    {
        // The deploy user makes backups and www-data lists them; a 0700 folder broke the page.
        $root = sys_get_temp_dir().'/kbn-perm-'.uniqid();
        config(['filesystems.disks.local.root' => $root]);
        Storage::forgetDisk('local');

        Storage::disk('local')->put("{$this->dir}/backup.zip", 'zip');

        $this->assertSame(0040, fileperms("{$root}/{$this->dir}") & 0040, 'Group can read the folder');
        $this->assertSame(0040, fileperms("{$root}/{$this->dir}/backup.zip") & 0040, 'Group can read the zip');
        exec('rm -rf '.escapeshellarg($root));
    }
}
