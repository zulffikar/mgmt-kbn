<?php

namespace Tests\Feature;

use App\Models\EggDistribution;
use App\Models\ScheduleMonth;
use App\Models\Shift;
use App\Models\SwapRequest;
use App\Models\User;
use App\Notifications\EggsReceived;
use App\Notifications\EmailCheck;
use App\Notifications\SchedulePublished;
use App\Notifications\ShiftReminder;
use Filament\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** Emails to members are friendly Indonesian, with the dates and the prayer lines in it. */
class IndonesianEmailTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-22 17:00:00'); // a Sunday
        config(['kebun.mail_cc' => null]);
    }

    private function member(string $name): User
    {
        $user = User::where('name', $name)->firstOrFail();
        $user->update(['email' => strtolower($name).'@real.example']); // placeholder addresses get no email

        return $user;
    }

    /** @return array{subject: string, text: string} the last email the array mailer was given */
    private function lastMail(): array
    {
        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();

        return ['subject' => $message->getSubject(), 'text' => html_entity_decode(strip_tags($message->getHtmlBody()))];
    }

    public function test_the_reminder_is_friendly_indonesian_and_starts_with_bismillah_and_ends_with_alhamdulillah(): void
    {
        $gomet = $this->member('Gomet');
        $shift = Shift::whereDate('date', '2026-11-23')->where('session', 'morning')->firstOrFail();
        $gomet->notify(new ShiftReminder($shift));

        $mail = $this->lastMail();
        $this->assertSame('Pengingat: tugas Pagi besok, 05.00–08.00', $mail['subject']);
        $this->assertStringContainsString('Halo Pak Gomet,', $mail['text']);
        $this->assertStringContainsString('Senin, 23 November', $mail['text']);
        $this->assertStringContainsString('Yang dikerjakan:', $mail['text']);
        $this->assertStringContainsString('Menyiram Tanaman', $mail['text']);
        $this->assertStringContainsString('Memberi Makan dan Minum Ayam', $mail['text']);
        $this->assertStringContainsString('Sebelum memberi pakan, mulai dengan membaca Bismillah', $mail['text']);
        $this->assertStringContainsString('ucapkan Alhamdulillah', $mail['text']);
        $this->assertLessThan(strpos($mail['text'], 'ucapkan Alhamdulillah'), strpos($mail['text'], 'membaca Bismillah'), 'Bismillah comes first');
        $this->assertStringContainsString('Salam hangat', $mail['text']);
        $this->assertStringNotContainsString('Regards', $mail['text']);
        $this->assertStringContainsString('Kalau tombol', $mail['text']); // the "trouble clicking" note is translated too
    }

    public function test_a_reminder_pressed_by_someone_says_who_asked(): void
    {
        $shift = Shift::whereDate('date', '2026-11-23')->where('session', 'morning')->firstOrFail();
        $this->member('Gomet')->notify(new ShiftReminder($shift, $this->member('Awan')));

        $mail = $this->lastMail();
        $this->assertSame('Pak Awan mengingatkan: tugas Pagi besok, 05.00–08.00', $mail['subject']);
        $this->assertStringContainsString('Pak Awan minta kami mengingatkan Bapak.', $mail['text']);
    }

    public function test_the_published_schedule_lists_my_shifts_in_indonesian(): void
    {
        $month = ScheduleMonth::first();
        $this->member('Awan')->notify(new SchedulePublished($month));

        $mail = $this->lastMail();
        $this->assertSame('Jadwal tugas November 2026 sudah keluar', $mail['subject']);
        $this->assertMatchesRegularExpression('/(Senin|Selasa|Rabu|Kamis|Jumat|Sabtu|Minggu), \d+ November · (Pagi|Sore), \d\d\.00–\d\d\.00/u', $mail['text']);
        $this->assertStringContainsString('Tidak perlu izin admin', $mail['text']);
    }

    public function test_swap_and_egg_emails_are_indonesian(): void
    {
        $hernu = $this->member('Hernu');
        $ferandy = $this->member('Ferandy');
        $swap = SwapRequest::ask($hernu, Shift::whereDate('date', '2026-11-24')->where('session', 'morning')->firstOrFail(), $ferandy, Shift::whereDate('date', '2026-11-24')->where('session', 'evening')->firstOrFail(), 'Ada acara keluarga');

        $mail = $this->lastMail(); // to Ferandy
        $this->assertSame('Pak Hernu minta tolong tukar jadwal', $mail['subject']);
        $this->assertStringContainsString('Selasa, 24 November · Pagi', $mail['text']);
        $this->assertStringContainsString('Sebagai gantinya, beliau mengambil tugas Bapak Selasa, 24 November · Sore', $mail['text']);
        $this->assertStringContainsString('Pesan dari Pak Hernu: "Ada acara keluarga"', $mail['text']);

        $swap->accept();
        $mail = $this->lastMail(); // to Hernu
        $this->assertSame('Pak Ferandy setuju tukar jadwal', $mail['subject']);
        $this->assertStringContainsString('Terima kasih, Pak Ferandy sudah menyanggupi.', $mail['text']);

        $this->member('Dito')->notify(new EggsReceived(EggDistribution::create(['distributed_on' => '2026-11-21', 'user_id' => $this->member('Dito')->id, 'quantity' => 4, 'notes' => 'Pembagian mingguan', 'created_by_id' => $hernu->id])));
        $mail = $this->lastMail();
        $this->assertSame('Ada 4 butir telur untuk keluarga Bapak', $mail['subject']);
        $this->assertStringContainsString('Alhamdulillah, 4 butir telur sudah dicatat untuk keluarga Bapak pada Sabtu, 21 November.', $mail['text']);
    }

    public function test_the_email_check_and_the_password_reset_are_indonesian(): void
    {
        $awan = $this->member('Awan');
        $awan->notify(new EmailCheck);
        $this->assertSame('Email Bapak sudah terdaftar', $this->lastMail()['subject']);

        $notification = new ResetPassword(Password::createToken($awan));
        $notification->url = 'https://example.test/reset';
        $awan->notify($notification);

        $mail = $this->lastMail();
        $this->assertSame('Atur ulang kata sandi', $mail['subject']);
        $this->assertStringContainsString('Tautan ini berlaku 60 menit.', $mail['text']);
        $this->assertStringContainsString('Kalau bukan Bapak yang meminta', $mail['text']);
    }

    public function test_the_bell_notification_is_indonesian_too_and_the_screens_stay_english(): void
    {
        $gomet = $this->member('Gomet');
        $gomet->notify(new ShiftReminder(Shift::whereDate('date', '2026-11-23')->where('session', 'morning')->firstOrFail()));

        $data = $gomet->notifications()->latest()->first()->data;
        $this->assertSame('Pengingat: tugas Pagi besok, 05.00–08.00', $data['title']);
        $this->assertSame('Mulai dengan Bismillah, tutup dengan Alhamdulillah.', $data['body']);

        $this->assertSame('en', app()->getLocale());
        $this->assertSame('Morning', Shift::first()->session->getLabel());
    }
}
