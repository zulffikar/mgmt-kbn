<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\BaselineData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * One-time setup of a fresh (production) installation, after `migrate`: roles, tasks,
 * default settings, and the first admin. Everyone else is added under Members.
 * Running it again changes nothing that already exists.
 */
class InstallApp extends Command
{
    protected $signature = 'app:install
        {--name= : First admin\'s name}
        {--email= : First admin\'s real email address}
        {--password= : First admin\'s password (prompted, hidden, when omitted)}';

    protected $description = 'Set up a fresh installation: roles, tasks, default settings, and the first admin';

    public function handle(): int
    {
        $roles = BaselineData::install();
        $this->info('Roles, tasks, and default settings are in place.');

        $existing = User::role($roles['admin']->name)->first();
        if ($existing) {
            $this->info("An admin already exists ({$existing->email}); no admin created.");

            return $this->finish();
        }

        $data = $this->askForAdmin();
        if ($data === null) {
            return self::FAILURE;
        }

        $admin = User::create($data + ['is_active' => true]);
        $admin->setAdmin(true);
        $this->info("Admin created: {$admin->email}");

        return $this->finish();
    }

    /** @return array{name: string, email: string, password: string}|null */
    private function askForAdmin(): ?array
    {
        $interactive = $this->input->isInteractive();
        $data = [
            'name' => $this->option('name') ?: ($interactive ? text('Admin name', required: true) : null),
            'email' => $this->option('email') ?: ($interactive ? text('Admin email (a real address: reset links and reminders go here)', required: true) : null),
            'password' => $this->option('password') ?: ($interactive ? password('Password (at least 12 characters)', required: true) : null),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(12)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return null;
        }

        return $validator->validated();
    }

    /** Reminds about settings that are easy to forget on a real server. */
    private function finish(): int
    {
        if (app()->isProduction()) {
            $host = parse_url((string) config('app.url'), PHP_URL_HOST);

            if (in_array($host, [null, 'localhost', '127.0.0.1'], true)) {
                $this->warn('APP_URL is '.config('app.url').': set it to the real address, or links in emails and the QR code will be wrong.');
            }
            if (blank(config('backup.backup.password'))) {
                $this->warn('BACKUP_ARCHIVE_PASSWORD is empty: backups contain .env, so set a password to encrypt them.');
            }
        }

        $this->line('Next: log in, add the other members under Members, then generate and publish a schedule under Monthly schedules.');

        return self::SUCCESS;
    }
}
