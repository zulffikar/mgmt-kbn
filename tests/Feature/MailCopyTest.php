<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\EmailCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailCopyTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    /** @return array<int, string> the CC addresses of the last email the array mailer "sent" */
    private function lastCc(): array
    {
        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();

        return array_map(fn ($address) => $address->getAddress(), $message->getCc());
    }

    public function test_every_email_is_copied_to_the_developer_address(): void
    {
        config(['kebun.mail_cc' => 'dev@example.com']);

        $awan = User::where('name', 'Awan')->firstOrFail();
        $awan->update(['email' => 'awan@real.example']);
        $awan->notify(new EmailCheck);

        $this->assertSame(['dev@example.com'], $this->lastCc());
    }

    public function test_no_copy_is_added_when_the_setting_is_empty_or_the_developer_is_already_a_recipient(): void
    {
        config(['kebun.mail_cc' => null]);
        Mail::raw('one', fn ($m) => $m->to('awan@real.example'));
        $this->assertSame([], $this->lastCc());

        config(['kebun.mail_cc' => 'Dev@Example.com']);
        Mail::raw('two', fn ($m) => $m->to('dev@example.com'));
        $this->assertSame([], $this->lastCc());
    }
}
