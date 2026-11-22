<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\EditProfile;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\TestCase;

class PasswordAndProfileTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function user(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    private function canLogIn(string $email, string $password): bool
    {
        return Auth::guard()->validate(['email' => $email, 'password' => $password]);
    }

    public function test_a_member_requests_a_reset_link_and_unknown_emails_get_nothing(): void
    {
        Notification::fake();

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => 'nobody@kebunkomunal.com'])
            ->call('request');
        Notification::assertNothingSent();

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => 'awan@kebunkomunal.com'])
            ->call('request');
        Notification::assertSentTo($this->user('Awan'), ResetPasswordNotification::class);
        Notification::assertCount(1);
    }

    public function test_the_reset_link_sets_a_new_password_once(): void
    {
        $awan = $this->user('Awan');
        $token = Password::createToken($awan);

        Livewire::test(ResetPassword::class, ['email' => $awan->email, 'token' => $token])
            ->fillForm(['password' => 'brand-new-pass', 'passwordConfirmation' => 'brand-new-pass'])
            ->call('resetPassword')
            ->assertHasNoFormErrors();

        $this->assertTrue($this->canLogIn($awan->email, 'brand-new-pass'));
        $this->assertFalse($this->canLogIn($awan->email, 'password'));

        // The same token cannot be used again.
        Livewire::test(ResetPassword::class, ['email' => $awan->email, 'token' => $token])
            ->fillForm(['password' => 'another-pass-1', 'passwordConfirmation' => 'another-pass-1'])
            ->call('resetPassword');
        $this->assertFalse($this->canLogIn($awan->email, 'another-pass-1'));
    }

    public function test_a_wrong_token_does_not_reset_anything(): void
    {
        $awan = $this->user('Awan');

        Livewire::test(ResetPassword::class, ['email' => $awan->email, 'token' => 'not-a-real-token'])
            ->fillForm(['password' => 'brand-new-pass', 'passwordConfirmation' => 'brand-new-pass'])
            ->call('resetPassword');

        $this->assertTrue($this->canLogIn($awan->email, 'password'));
        $this->assertFalse($this->canLogIn($awan->email, 'brand-new-pass'));
    }

    public function test_a_member_updates_their_own_name_freely_but_the_email_needs_the_current_password(): void
    {
        $awan = $this->user('Awan');
        $this->actingAs($awan);

        Livewire::test(EditProfile::class)
            ->fillForm(['name' => 'Awan S'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Awan S', $awan->refresh()->name);

        Livewire::test(EditProfile::class)
            ->fillForm(['email' => 'awan.real@gmail.com'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);
        $this->assertSame('awan@kebunkomunal.com', $awan->refresh()->email);

        Livewire::test(EditProfile::class)
            ->fillForm(['email' => 'awan.real@gmail.com', 'currentPassword' => 'password'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('awan.real@gmail.com', $awan->refresh()->email);
        $this->assertFalse($awan->isAdmin(), 'The profile page never changes roles');
    }

    public function test_changing_the_password_needs_the_current_one(): void
    {
        $awan = $this->user('Awan');
        $this->actingAs($awan);

        Livewire::test(EditProfile::class)
            ->fillForm(['password' => 'brand-new-pass', 'passwordConfirmation' => 'brand-new-pass', 'currentPassword' => 'wrong'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);
        $this->assertTrue($this->canLogIn($awan->email, 'password'));

        Livewire::test(EditProfile::class)
            ->fillForm(['password' => 'brand-new-pass', 'passwordConfirmation' => 'brand-new-pass', 'currentPassword' => 'password'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertTrue($this->canLogIn($awan->email, 'brand-new-pass'));
    }
}
