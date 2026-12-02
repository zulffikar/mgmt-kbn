<?php

namespace Tests\Feature;

use App\Filament\Actions\OnboardingAction;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\EditProfile;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\ShiftReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** A member can add a second email (for example a spouse); both addresses get the same emails. */
class SecondEmailTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        config(['kebun.mail_cc' => null]);
    }

    private function user(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    private function reminder(User $user): void
    {
        $user->notify(new ShiftReminder(Shift::whereDate('date', '2026-11-23')->where('session', 'morning')->firstOrFail()));
    }

    private function openOnboardingForm()
    {
        session(['onboarding_shown' => true]);

        return Livewire::test(Dashboard::class);
    }

    /** @return array<int, array<int, string>> the "to" addresses of every email sent so far */
    private function sentTo(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()
            ->map(fn ($m) => array_map(fn ($a) => $a->getAddress(), $m->getOriginalMessage()->getTo()))->all();
    }

    public function test_one_email_goes_to_both_addresses(): void
    {
        $awan = $this->user('Awan');
        $awan->update(['email' => 'awan@real.example', 'second_email' => 'istri.awan@real.example']);

        $this->reminder($awan);

        $this->assertSame([['awan@real.example', 'istri.awan@real.example']], $this->sentTo());
    }

    public function test_without_a_second_address_nothing_changes(): void
    {
        $awan = $this->user('Awan');
        $awan->update(['email' => 'awan@real.example']);

        $this->reminder($awan);

        $this->assertSame([['awan@real.example']], $this->sentTo());
    }

    public function test_a_placeholder_login_email_is_skipped_but_the_real_second_one_gets_the_mail(): void
    {
        $awan = $this->user('Awan'); // awan@kebunkomunal.com
        $awan->update(['second_email' => 'istri.awan@real.example']);

        $this->reminder($awan);

        $this->assertSame([['istri.awan@real.example']], $this->sentTo());
    }

    public function test_a_placeholder_second_email_is_never_mailed_and_the_same_address_twice_counts_once(): void
    {
        $awan = $this->user('Awan');
        $awan->update(['email' => 'awan@real.example', 'second_email' => 'istri@kebunkomunal.com']);
        $this->assertSame(['awan@real.example'], $awan->mailAddresses());

        $awan->update(['second_email' => 'AWAN@real.example']);
        $this->assertSame(['awan@real.example'], $awan->mailAddresses());
    }

    public function test_the_member_with_two_placeholders_and_the_one_with_emails_off_get_only_the_bell(): void
    {
        $awan = $this->user('Awan');
        $awan->update(['second_email' => 'istri@kebunkomunal.com']);
        $this->assertSame(['database'], $awan->notificationChannels());

        $awan->update(['email' => 'awan@real.example', 'second_email' => 'istri@real.example', 'email_notifications' => false]);
        $this->assertSame(['database'], $awan->notificationChannels());
    }

    public function test_the_profile_saves_a_second_email_and_refuses_bad_ones(): void
    {
        $awan = $this->user('Awan');
        $this->actingAs($awan);

        Livewire::test(EditProfile::class)->fillForm(['second_email' => 'istri@kebunkomunal.com'])->call('save')->assertHasFormErrors(['second_email']);
        Livewire::test(EditProfile::class)->fillForm(['second_email' => 'awan@kebunkomunal.com'])->call('save')->assertHasFormErrors(['second_email']);
        Livewire::test(EditProfile::class)->fillForm(['second_email' => 'bukan-email'])->call('save')->assertHasFormErrors(['second_email']);
        $this->assertNull($awan->refresh()->second_email);

        Livewire::test(EditProfile::class)->fillForm(['second_email' => 'istri@real.example', 'currentPassword' => 'password'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('istri@real.example', $awan->refresh()->second_email);

        Livewire::test(EditProfile::class)->fillForm(['second_email' => '', 'currentPassword' => 'password'])->call('save')->assertHasNoFormErrors();
        $this->assertNull($awan->refresh()->second_email, 'emptying the field removes it');
    }

    public function test_the_first_login_pop_up_can_set_it_and_is_fine_without_it(): void
    {
        $awan = $this->user('Awan');
        $this->actingAs($awan);
        $details = ['email' => 'awan@real.example', 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password', 'email_notifications' => true];

        $this->openOnboardingForm()
            ->callAction('onboarding', $details + ['second_email' => 'awan@real.example'])
            ->assertHasActionErrors(['second_email']);
        $this->assertFalse($awan->refresh()->isOnboarded());

        $this->openOnboardingForm()
            ->callAction('onboarding', $details + ['second_email' => 'istri@real.example'])
            ->assertHasNoActionErrors();
        $this->assertSame('istri@real.example', $awan->refresh()->second_email);
        $this->assertTrue($awan->isOnboarded());
        $this->assertSame(OnboardingAction::isDue($awan), false);
        // The test email went to both addresses.
        $this->assertSame([['awan@real.example', 'istri@real.example']], $this->sentTo());
    }

    public function test_the_developer_copy_still_goes_along(): void
    {
        config(['kebun.mail_cc' => 'dev@example.com']);
        $awan = $this->user('Awan');
        $awan->update(['email' => 'awan@real.example', 'second_email' => 'istri@real.example']);

        $this->reminder($awan);

        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertCount(2, $message->getTo());
        $this->assertSame('dev@example.com', $message->getCc()[0]->getAddress());
    }
}
