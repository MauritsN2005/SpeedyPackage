<?php

/*
 * Hier voeg ik projectinstellingen toe die bij het starten van Laravel ingaan.
 */

namespace App\Providers;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\Mime\Address;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Deze plek is beschikbaar voor eigen services. De huidige services kan Laravel zelf laden.
     */
    public function register(): void {}

    /**
     * Lokaal schrijf ik mails mee in het log zodat ik de links kan terugvinden als SMTP hapert.
     */
    public function boot(): void
    {
        Event::listen(MessageSending::class, function (MessageSending $event): void {
            if (! $this->app->isLocal()) {
                return;
            }

            $message = $event->message;
            $body = $message->getTextBody() ?? $message->getHtmlBody();

            try {
                Log::channel('mail')->info('SpeedyPackage-mail klaargezet', [
                    'aan' => array_map(fn (Address $address): string => $address->getAddress(), $message->getTo()),
                    'onderwerp' => $message->getSubject(),
                    'bericht' => is_string($body) ? $body : null,
                ]);
            } catch (Throwable $error) {
                report($error);
            }
        });
    }
}
