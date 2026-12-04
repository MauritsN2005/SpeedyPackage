<?php

/*
 * Hier test ik wat er met de lokale mailkopie gebeurt als verzenden niet lukt of de site buiten lokaal
 * draait.
 */

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;

// Ik laat de testmailserver een fout geven. Daarna zoek ik de verificatielink op in een tijdelijk
// logbestand.
test('een verificatiemail blijft lokaal vindbaar als de mailserver uitvalt', function () {
    $this->app->instance('env', 'local');
    $user = User::factory()->unverified()->make(['id' => 42, 'email' => 'mailproef@example.test']);
    $path = tempnam(sys_get_temp_dir(), 'speedypackage-mail-');
    config([
        'mail.default' => 'array',
        'logging.channels.mail' => ['driver' => 'single', 'path' => $path],
    ]);
    $transport = Mockery::mock(TransportInterface::class);
    $transport->shouldReceive('send')->once()->andThrow(new TransportException('Mailserver onbereikbaar'));
    Mail::mailer('array')->setSymfonyTransport($transport);

    try {
        expect(fn () => $user->sendEmailVerificationNotification())->toThrow(TransportException::class, 'Mailserver onbereikbaar');

        $log = file_get_contents($path);
        expect($log)->toContain($user->email, 'Bevestig je e-mailadres bij SpeedyPackage');
        expect(preg_match('~https?://[^\s"<>]+/email/verify/42/[a-f0-9]+\?expires=\d+&signature=[a-f0-9]+~', $log, $matches))->toBe(1);
        expect(URL::hasValidSignature(Request::create($matches[0])))->toBeTrue();
    } finally {
        Log::forgetChannel('mail');
        unlink($path);
    }
});

// Op een andere omgeving moet de gewone mailer werken zonder een lokale kopie van het bericht.
test('buiten de lokale omgeving gaat een verificatiemail alleen naar de ingestelde mailer', function () {
    $this->app->instance('env', 'production');
    config(['mail.default' => 'array']);
    $user = User::factory()->unverified()->make(['id' => 42]);
    Log::shouldReceive('channel')->with('mail')->never();

    $user->sendEmailVerificationNotification();

    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
});
