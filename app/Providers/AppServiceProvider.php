<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Safety net (password reset and any future mail): never send to an address that is still a placeholder.
        // Returning false cancels the message, so no failed attempt and no developer copy of it.
        Event::listen(MessageSending::class, function (MessageSending $event) {
            $to = array_map(fn ($address) => $address->getAddress(), $event->message->getTo());

            if ($to !== [] && collect($to)->every(fn (string $address) => User::isPlaceholderEmail($address))) {
                Log::info('Email not sent: the address is still a placeholder.', ['to' => $to]);

                return false;
            }
        });

        // Developer copy of every outgoing email (MAIL_CC_ADDRESS), unless they are already a recipient.
        Event::listen(MessageSending::class, function (MessageSending $event) {
            $cc = config('kebun.mail_cc');
            $recipients = array_map(fn ($address) => strtolower($address->getAddress()), [
                ...$event->message->getTo(), ...$event->message->getCc(), ...$event->message->getBcc(),
            ]);

            if (filled($cc) && ! in_array(strtolower($cc), $recipients, true)) {
                $event->message->addCc($cc);
            }
        });
    }
}
