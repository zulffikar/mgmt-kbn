<?php

namespace App\Providers;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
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
