<?php

/*
 * Deze commando's gebruik ik voor het eerste beheeraccount, facturatietokens en nog te versturen
 * volgmails.
 */

use App\Models\BillingClient;
use App\Models\User;
use App\Services\Pakketten\ParcelNotifications;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

// Het wachtwoord voor het beheeraccount wordt gevraagd tijdens het uitvoeren van dit commando.
Artisan::command('speedypackage:beheerder {email} {--naam=Beheerder}', function (): int {
    $input = Validator::make([
        'email' => Str::lower($this->argument('email')),
        'name' => $this->option('naam'),
        'password' => $this->secret('Wachtwoord voor het beheeraccount'),
    ], [
        'email' => ['required', 'email', 'max:254', 'unique:users,email'],
        'name' => ['required', 'string', 'max:120'],
        'password' => ['required', Password::min(12)->letters()->numbers(), 'max:72'],
    ])->validate();

    User::create($input + ['role' => 'admin']);
    $this->info('Beheeraccount aangemaakt. Rond e-mailverificatie en 2FA af bij de eerste aanmelding.');

    return 0;
})->purpose('Maak het eerste beheeraccount aan');

// Ik geef het facturatiesysteem een eigen token met alleen de facturatierechten.
Artisan::command('speedypackage:facturatietoken {klant} {--dagen=90}', function (): int {
    $input = Validator::make(['name' => $this->argument('klant'), 'days' => $this->option('dagen')], [
        'name' => ['required', 'string', 'max:255'],
        'days' => ['required', 'integer', 'between:1,365'],
    ])->validate();
    $client = BillingClient::firstOrCreate(['name' => $input['name']]);
    if (! $client->is_active) {
        $this->error('Deze facturatieklant is gedeactiveerd.');

        return 1;
    }

    $token = $client->createToken('SpeedyPackage facturatie', ['billing:export'], now()->addDays((int) $input['days']));
    $this->line($token->plainTextToken);

    return 0;
})->purpose('Maak een Sanctum-token voor een facturatieklant aan');

// Ik pak de pakketten op waarvoor nog geen succesvolle mailverzending is vastgelegd.
Artisan::command('speedypackage:volgmails', function (ParcelNotifications $notifications): int {
    DB::table('parcel_details')->whereNull('notification_sent_at')
        ->chunkById(50, function ($batch) use ($notifications): void {
            foreach ($batch as $parcel) {
                $notifications->attempt($parcel->parcel_id);
            }
        }, 'parcel_id');

    return 0;
})->purpose('Verstuur openstaande Track & Trace-mails opnieuw');

// Laravel plant beide taken om de vijf minuten en slaat een nieuwe ronde over als de vorige nog draait.
Schedule::command('speedypackage:verkeer')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('speedypackage:volgmails')->everyFiveMinutes()->withoutOverlapping(10);
