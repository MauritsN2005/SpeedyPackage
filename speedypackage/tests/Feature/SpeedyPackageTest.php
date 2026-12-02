<?php

use App\Models\BillingClient;
use App\Models\Parcel;
use App\Models\User;
use App\Services\Pakketten\ParcelScan;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PragmaRX\Google2FA\Google2FA;

uses(LazilyRefreshDatabase::class);

function speedyUser(string $role = 'customer', ?string $region = null, array $attributes = []): User
{
    return User::factory()->create($attributes + [
        'role' => $role,
        'region_code' => $region,
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => encrypt(json_encode(['herstel-code'])),
        'two_factor_confirmed_at' => now(),
    ]);
}

function speedyParcel(User $sender, string $code = '0123456789ABCDEF', ?string $recipientEmail = null): Parcel
{
    return Parcel::create([
        'tracking_code' => $code,
        'sender_user_id' => $sender->id,
        'sender_name' => 'Testafzender',
        'sender_street' => 'Testlaan',
        'sender_house_number' => '8',
        'sender_postcode' => '1011AB',
        'sender_city' => 'Amsterdam',
        'recipient_name' => 'Testontvanger',
        'recipient_email' => $recipientEmail ?? 'ontvanger@example.test',
        'recipient_street' => 'Teststraat',
        'recipient_house_number' => '10A-BS',
        'recipient_postcode' => '3581WX',
        'recipient_city' => 'Utrecht',
        'region_code' => 'UT',
    ]);
}

function speedyHandoff(Parcel $parcel, User $depot, User $courier): void
{
    foreach ([2 => 'Distributiecentrum', 3 => 'UT-01', 4 => 'Utrecht'] as $stage => $location) {
        $parcel->events()->create([
            'stage' => $stage, 'actor_id' => $depot->id, 'method' => 'handmatig', 'location_label' => $location,
            'courier_id' => $stage === 4 ? $courier->id : null,
        ]);
    }
}

test('registratie gebruikt bevestigde adressen en stuurt een volgmail met een etiket', function () {
    $sender = speedyUser();
    $recipient = speedyUser();
    $this->actingAs($sender);
    Http::preventStrayRequests();
    Http::fake(['https://api.pdok.nl/bzk/locatieserver/search/v3_1/free*' => function ($request) {
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
        $utrecht = str_contains($query['fq'], '3581WX');

        return Http::response(['response' => ['docs' => [[
            'postcode' => $utrecht ? '3581WX' : '1011AB',
            'huis_nlt' => $utrecht ? '10A-BS' : '8',
            'straatnaam' => $utrecht ? 'Teststraat' : 'Testlaan',
            'woonplaatsnaam' => $utrecht ? 'Utrecht' : 'Amsterdam',
            'provincieafkorting' => $utrecht ? 'UT' : 'NH',
            'centroide_ll' => 'POINT(5.13338475 52.08876986)',
        ]]]]);
    }]);

    $senderChoice = $this->postJson(route('adressen.zoeken'), ['postcode' => '1011 ab', 'house_number' => '8'])
        ->assertOk()->json('addresses.0.token');
    $recipientChoice = $this->postJson(route('adressen.zoeken'), ['postcode' => '3581 WX', 'house_number' => '10a-bs'])
        ->assertOk()->json('addresses.0.token');
    $data = [
        'sender_name' => '<Afzender>', 'sender_postcode' => '1011 AB', 'sender_house_number' => '8', 'sender_address' => $senderChoice,
        'recipient_name' => 'Ontvanger', 'recipient_email' => $recipient->email,
        'recipient_postcode' => '3581 WX', 'recipient_house_number' => '10A-BS', 'recipient_address' => $recipientChoice,
        'weight_grams' => 750, 'length_cm' => '22.5', 'width_cm' => 12, 'height_cm' => 5, 'parcel_type' => 'breekbaar',
    ];
    $this->post(route('pakket.store'), array_replace($data, ['recipient_house_number' => '11']))
        ->assertSessionHasErrors('recipient_address');
    expect(Parcel::count())->toBe(0);

    $response = $this->post(route('pakket.store'), $data);
    $parcel = Parcel::sole();
    $response->assertRedirect(route('pakket.show', $parcel));
    Http::assertSentCount(2);
    expect($parcel->region_code)->toBe('UT')->and($parcel->recipient_house_number)->toBe('10A-BS');
    $this->assertDatabaseHas('parcel_details', ['parcel_id' => $parcel->id, 'weight_grams' => 750, 'parcel_type' => 'breekbaar']);
    $this->assertDatabaseHas('parcel_recipients', ['parcel_id' => $parcel->id, 'user_id' => $recipient->id]);
    $message = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    expect($message->getTo()[0]->getAddress())->toBe($recipient->email)
        ->and($message->getTextBody())->toContain($parcel->displayCode(), route('klant.volgen', ['code' => $parcel->tracking_code]))
        ->not->toContain('/scan/');
    $this->get(route('pakket.show', $parcel))->assertOk()->assertSee('<Afzender>')->assertDontSee('<Afzender>', escape: false);
    $label = $this->get(route('pakket.etiket', $parcel))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($label->getContent())->toStartWith('%PDF');
    $this->actingAs($recipient)->get(route('klant.volgen', ['code' => $parcel->displayCode()]))
        ->assertRedirect(route('pakket.show', $parcel));
});

test('het volledige pakketverloop is geordend, dubbelvast en kan handmatig bij buren eindigen', function () {
    $sender = speedyUser();
    $depot = speedyUser('depot');
    $courier = speedyUser('courier', 'UT');
    $otherCourier = speedyUser('courier', 'NH');
    $parcel = speedyParcel($sender);
    DB::table('parcel_details')->insert([
        'parcel_id' => $parcel->id, 'registered_by' => $sender->id, 'weight_grams' => 1200,
        'length_cm' => 30, 'width_cm' => 20, 'height_cm' => 12, 'parcel_type' => 'standaard',
        'recipient_latitude' => 52.08, 'recipient_longitude' => 5.13,
    ]);
    $confirm = route('pakket.bevestigen', $parcel);
    $this->actingAs($sender)->post($confirm, ['step' => 3])->assertSessionHasErrors('stap');
    foreach ([2, 3] as $step) {
        $this->post($confirm, compact('step'))->assertRedirect(route('pakket.show', $parcel));
    }

    $this->actingAs($depot);
    $signed = app(ParcelScan::class)->signedUrl($parcel);
    $this->get($signed)->assertRedirect(route('pakket.show', $parcel));
    $this->post($confirm, ['step' => 4, 'scan' => $signed, 'courier_id' => $otherCourier->id])->assertSessionHasErrors('courier_id');
    $this->post($confirm, ['step' => 4, 'scan' => $signed, 'courier_id' => $courier->id])->assertSessionHasNoErrors();
    foreach ([5, 6, 7, 8] as $step) {
        $this->post($confirm, ['step' => $step, 'scan' => $signed])->assertSessionHasNoErrors();
    }
    $this->post($confirm, ['step' => 9, 'scan' => $signed, 'sorting_bin' => 'NH-01'])->assertSessionHasErrors('sorting_bin');
    $this->post($confirm, ['step' => 9, 'scan' => $signed, 'sorting_bin' => 'UT-01'])->assertSessionHasNoErrors();
    $this->post($confirm, ['step' => 9, 'scan' => $signed, 'sorting_bin' => 'UT-01'])->assertSessionHas('success', 'Deze pakketstap was al bevestigd.');
    $this->post($confirm, ['step' => 10, 'scan' => $signed, 'courier_id' => $courier->id])->assertSessionHasNoErrors();

    $this->actingAs($otherCourier)->get(route('pakket.show', $parcel))->assertForbidden();
    $this->actingAs($courier)->get(route('koerier.index'))->assertOk()->assertSee('Teststraat');
    $input = ['step' => 12, 'outcome' => 'buren', 'neighbour_house_number' => '12', 'scan' => $parcel->displayCode()];
    $this->post($confirm, $input)->assertSessionHasErrors('stap');
    $this->post($confirm, ['step' => 11, 'scan' => $signed])->assertSessionHasNoErrors();
    $this->get(route('koerier.index'))->assertOk()->assertSee('Onderweg naar ontvanger');
    $this->post(route('pakket.afwijking', $parcel), ['kind' => 'niet_thuis', 'scan' => $signed])->assertSessionHasNoErrors();
    $this->post($confirm, array_replace($input, ['scan' => $signed.'&rayon=NH']))->assertSessionHasErrors('scan');
    $this->post($confirm, $input)->assertSessionHasNoErrors();
    $this->post($confirm, $input)->assertSessionHas('success', 'Deze pakketstap was al bevestigd.');
    $this->post($confirm, ['step' => 13, 'scan' => $signed])->assertSessionHasErrors('step');
    $this->assertDatabaseCount('parcel_checkpoints', 7);
    $this->assertDatabaseCount('parcel_events', 5);
    $this->assertDatabaseHas('parcel_events', ['parcel_id' => $parcel->id, 'stage' => 5, 'method' => 'handmatig']);
    $this->assertDatabaseHas('parcel_delivery_proofs', ['parcel_id' => $parcel->id, 'outcome' => 'buren', 'neighbour_house_number' => '12']);
    $this->assertDatabaseMissing('parcel_incidents', ['parcel_id' => $parcel->id, 'kind' => 'niet_thuis', 'resolved_at' => null]);
    $this->get(route('pakket.show', $parcel))->assertOk()->assertSee([
        'Pakket aangemeld', 'Pakket wordt ingepakt', 'Klaar voor ophalen', 'Opgehaald door koerier',
        'Aangekomen bij distributiecentrum', 'Pakket wordt gesorteerd', 'Onderweg naar provinciaal verzamelpunt',
        'Aangekomen bij provinciaal verzamelpunt', 'Klaar voor bezorging', 'Meegegeven aan chauffeur',
        'Onderweg naar ontvanger', 'Ontvanger niet thuis', 'Afgeleverd bij buren',
    ])->assertDontSee('Pakket kan gefactureerd worden');
    $this->actingAs($depot)->get(route('pakket.show', $parcel))->assertOk()->assertSee('Pakket kan gefactureerd worden');
    $this->get(route('distributie.index', ['werk' => 'afgeleverd']))->assertOk()->assertSee('Pakket kan gefactureerd worden');
});

test('schade pauzeert het proces en een depotretour kan niet worden gefactureerd', function (string $returnKind, string $returnLabel) {
    $depot = speedyUser('depot');
    $courier = speedyUser('courier', 'UT');
    $parcel = speedyParcel(speedyUser());
    speedyHandoff($parcel, $depot, $courier);
    $incidentUrl = route('pakket.afwijking', $parcel);
    $this->actingAs($courier)->post($incidentUrl, ['scan' => $parcel->tracking_code, 'kind' => 'schade', 'note' => 'Verpakking gescheurd'])
        ->assertSessionHasNoErrors();
    $this->get(route('pakket.show', $parcel))->assertOk()->assertSee('Pakket beschadigd');
    $this->post(route('pakket.bevestigen', $parcel), ['step' => 11, 'scan' => $parcel->tracking_code])
        ->assertSessionHasErrors('stap');
    $issue = DB::table('parcel_incidents')->sole();
    $this->actingAs($depot)->post(route('distributie.afhandelen', [$parcel, $issue->id]), ['scan' => $parcel->tracking_code, 'resolution' => 'Herverpakt'])
        ->assertSessionHasNoErrors();
    $this->actingAs($courier)->post($incidentUrl, ['scan' => $parcel->tracking_code, 'kind' => $returnKind, 'note' => 'Adres niet bereikbaar'])
        ->assertSessionHasNoErrors();
    $this->get(route('pakket.show', $parcel))->assertOk()->assertSee($returnLabel);
    $return = DB::table('parcel_incidents')->where('kind', $returnKind)->sole();
    $this->actingAs($depot)->post(route('distributie.afhandelen', [$parcel, $return->id]), ['scan' => $parcel->tracking_code, 'resolution' => 'Pakket weer in depot'])
        ->assertSessionHasNoErrors();
    $this->get(route('pakket.show', $parcel))->assertOk()->assertSee('Retour ontvangen in het depot');
    $this->assertDatabaseMissing('parcel_events', ['parcel_id' => $parcel->id, 'stage' => 5]);
    $this->assertDatabaseHas('parcel_overview', ['parcel_id' => $parcel->id, 'billing_status' => 'niet_bezorgd']);
})->with([
    'retour' => ['retour_depot', 'Retour naar distributiecentrum'],
    'niet leverbaar' => ['niet_bezorgbaar', 'Pakket niet leverbaar'],
]);

test('een pakket bij een verzamelpunt wacht tot het depot de bezorging hervat', function () {
    $depot = speedyUser('depot');
    $courier = speedyUser('courier', 'UT');
    $parcel = speedyParcel(speedyUser());
    speedyHandoff($parcel, $depot, $courier);
    $confirm = route('pakket.bevestigen', $parcel);
    $report = route('pakket.afwijking', $parcel);
    $scan = $parcel->tracking_code;

    $this->actingAs($depot)->post($confirm, ['step' => 11, 'scan' => $scan])->assertForbidden();
    $this->actingAs($courier)->post($report, ['kind' => 'niet_thuis', 'scan' => $scan])->assertSessionHasErrors('kind');
    $this->post($confirm, ['step' => 11, 'scan' => $scan])->assertSessionHasNoErrors();
    $this->post($report, ['kind' => 'niet_thuis', 'scan' => $scan])->assertSessionHasNoErrors();
    $this->post($report, ['kind' => 'naar_verzamelpunt', 'scan' => $scan])->assertSessionHasNoErrors();
    $this->get(route('koerier.index'))->assertOk()->assertSee('Naar verzamelpunt');
    $this->post($confirm, ['step' => 12, 'scan' => $scan, 'outcome' => 'ontvanger'])->assertSessionHasErrors('stap');
    $this->assertDatabaseMissing('parcel_events', ['parcel_id' => $parcel->id, 'stage' => 5]);

    $issue = DB::table('parcel_incidents')->where('kind', 'naar_verzamelpunt')->sole();
    $this->actingAs($depot)->get(route('pakket.show', $parcel))->assertOk()
        ->assertSee(['Ontvanger niet thuis', 'Naar verzamelpunt', 'Bezorging hervatten'])
        ->assertDontSee('Pakket kan gefactureerd worden');
    $this->post(route('distributie.afhandelen', [$parcel, $issue->id]), ['scan' => $scan, 'resolution' => 'Vrijgegeven voor bezorging'])
        ->assertSessionHasNoErrors();
    $this->actingAs($courier)->post($confirm, ['step' => 12, 'scan' => $scan, 'outcome' => 'ontvanger'])
        ->assertSessionHasNoErrors();
    $this->get(route('pakket.show', $parcel))->assertOk()->assertSee('Pakket afgeleverd');
});

test('de toegewezen koerier legt een afleverbewijs met de ondertekende QR-code vast', function () {
    $depot = speedyUser('depot');
    $courier = speedyUser('courier', 'UT');
    $parcel = speedyParcel(speedyUser());
    speedyHandoff($parcel, $depot, $courier);
    $qr = app(ParcelScan::class)->signedUrl($parcel);

    $this->actingAs($depot)->post(route('distributie.scan'), ['scan' => $qr])
        ->assertRedirect(route('pakket.show', $parcel));
    $this->actingAs(speedyUser('courier', 'UT'))->post(route('koerier.scan'), ['scan' => $qr])
        ->assertForbidden();

    $this->actingAs($courier)->get(route('koerier.index'))->assertOk()
        ->assertSee('Pakket scannen')->assertSee('Foto scannen');
    $this->post(route('koerier.scan'), ['scan' => str_replace('afz=1011AB', 'afz=1011AC', $qr)])
        ->assertSessionHasErrors('scan');
    $this->post(route('koerier.scan'), ['scan' => $qr])
        ->assertRedirect(route('pakket.show', $parcel))
        ->assertSessionHas('scan_proof.'.$parcel->id, $qr);
    $this->get(route('pakket.show', $parcel))->assertOk()
        ->assertSee($qr)->assertSee('Onderweg naar ontvanger');
    $this->assertDatabaseMissing('parcel_events', ['parcel_id' => $parcel->id, 'stage' => 5]);

    $this->post(route('pakket.bevestigen', $parcel), [
        'step' => 11, 'scan' => $qr,
    ])->assertSessionHasNoErrors()->assertRedirect(route('pakket.show', $parcel));
    $this->get(route('pakket.show', $parcel))->assertOk()->assertSee('Aflevering bevestigen');
    $this->post(route('pakket.bevestigen', $parcel), [
        'step' => 12, 'outcome' => 'ontvanger', 'scan' => $qr,
    ])->assertSessionHasNoErrors()->assertRedirect(route('pakket.show', $parcel));

    $this->assertDatabaseHas('parcel_events', ['parcel_id' => $parcel->id, 'actor_id' => $courier->id, 'stage' => 5, 'method' => 'qr']);
    $this->assertDatabaseHas('parcel_delivery_proofs', ['parcel_id' => $parcel->id, 'outcome' => 'ontvanger']);
    $this->actingAs($depot)->get(route('pakket.show', $parcel))->assertOk()
        ->assertSee(['Pakket afgeleverd', 'Pakket kan gefactureerd worden']);
    $this->post(route('pakket.afwijking', $parcel), ['scan' => $qr, 'kind' => 'verkeerde_scan', 'note' => 'Aflevering controleren'])
        ->assertSessionHasNoErrors();
    $this->get(route('distributie.index', ['werk' => 'afgeleverd']))->assertOk()->assertDontSee('Pakket kan gefactureerd worden');
});

test('een ontvanger krijgt na verificatie toegang tot eigen bezorggegevens en dezelfde retourbon', function () {
    Storage::fake('local');
    $recipient = speedyUser(attributes: ['email_verified_at' => null]);
    $parcel = speedyParcel(speedyUser(), recipientEmail: $recipient->email);
    $this->get(route('pakket.show', $parcel))->assertRedirect(route('login'));
    $this->actingAs($recipient)->get(route('pakket.retour', $parcel))->assertRedirect(route('verification.notice'));
    $this->assertDatabaseMissing('parcel_recipients', ['parcel_id' => $parcel->id]);

    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(10), [
        'id' => $recipient->id, 'hash' => sha1($recipient->email),
    ]);
    $this->get($url)->assertRedirect();
    $this->assertDatabaseHas('parcel_recipients', ['parcel_id' => $parcel->id, 'user_id' => $recipient->id]);
    $this->patch(route('pakket.voorkeuren', $parcel), ['instructions' => 'Bel aan bij de voordeur.', 'phone' => '0612345678'])
        ->assertSessionHasNoErrors();
    $this->assertDatabaseHas('parcel_delivery_preferences', ['parcel_id' => $parcel->id, 'phone' => '0612345678']);
    $first = $this->get(route('pakket.retour', $parcel))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $second = $this->get(route('pakket.retour', $parcel))->assertOk();
    expect($first->getContent())->toStartWith('%PDF')->toBe($second->getContent());

    $this->actingAs(speedyUser())->get(route('pakket.retour', $parcel))->assertForbidden();
});

test('alleen een actieve gebruiker met bevestigde tweestapsverificatie krijgt toegang', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('klant.index'))->assertRedirect(route('beveiliging'));
    $this->withSession(['auth.password_confirmed_at' => time()])->from(route('beveiliging'))
        ->post(route('two-factor.enable'))->assertRedirect();
    $secret = decrypt($user->fresh()->two_factor_secret);
    $authenticator = new Google2FA;
    $interval = $authenticator->getTimestamp();
    $otp = $authenticator->oathTotp($secret, $interval);
    $this->post(route('two-factor.confirm'), ['code' => $otp])->assertSessionHasNoErrors();
    $this->post(route('logout'))->assertRedirect('/');
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
    $this->post(route('two-factor.login.store'), ['code' => $otp])->assertSessionHasErrors('code');
    $this->post(route('two-factor.login.store'), ['code' => $authenticator->oathTotp($secret, $interval + 1)])
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->get(route('klant.index'))->assertOk();
    $user->update(['is_active' => false]);
    $this->actingAs($user->fresh())->get(route('klant.index'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('publieke registratie kent altijd de klantrol toe en vraagt om e-mailverificatie', function () {
    Notification::fake();
    $this->post(route('register.store'), [
        'name' => 'Nieuwe klant', 'email' => 'nieuw@example.test', 'role' => 'admin',
        'password' => 'eenGoedeTestcode42', 'password_confirmation' => 'eenGoedeTestcode42',
    ])->assertRedirect();
    $user = User::whereEmail('nieuw@example.test')->sole();
    expect($user->role)->toBe('customer')->and($user->email_verified_at)->toBeNull();
    Notification::assertSentTo($user, VerifyEmail::class);
});

test('facturatie exporteert alleen afgeleverde pakketten en bevestigt een export eenmalig', function () {
    $sender = speedyUser();
    $depot = speedyUser('depot');
    $courier = speedyUser('courier', 'UT');
    $delivered = speedyParcel($sender);
    speedyHandoff($delivered, $depot, $courier);
    $delivered->events()->create(['stage' => 5, 'actor_id' => $courier->id, 'method' => 'qr', 'location_label' => 'Utrecht']);
    speedyParcel($sender, '0123456789ABCDEG');
    $billingClient = BillingClient::create(['name' => 'Testfacturatie']);
    $endpoint = route('api.facturatie.exports');
    $this->postJson($endpoint)->assertUnauthorized();

    $token = $billingClient->createToken('test', ['billing:export'])->plainTextToken;
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->postJson($endpoint)->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
    $first = $this->withHeader('Idempotency-Key', 'voorbeeld-1')->postJson($endpoint)
        ->assertCreated()->assertJsonCount(1, 'data.pakketten')
        ->assertJsonPath('data.pakketten.0.tracking_code', $delivered->tracking_code);
    $id = $first->json('data.export_id');
    $this->postJson($endpoint)->assertOk()->assertExactJson($first->json());
    $this->withHeader('Idempotency-Key', 'voorbeeld-2')->postJson($endpoint)->assertCreated()->assertJsonCount(0, 'data.pakketten');
    $this->postJson(route('api.facturatie.bevestig', $id), ['factuurnummer' => 'SP-2026-42'])
        ->assertOk()->assertJsonPath('data.gefactureerd', 1);
    $this->postJson(route('api.facturatie.bevestig', $id), ['factuurnummer' => 'SP-2026-42'])->assertOk();
    $this->assertDatabaseHas('billing_confirmations', ['parcel_id' => $delivered->id, 'invoice_reference' => 'SP-2026-42']);
    $this->assertDatabaseCount('billing_export_items', 1);
});

test('accountbeheer is afgeschermd en bewaart de oorspronkelijke pakketgeschiedenis', function () {
    $admin = speedyUser('admin');
    $depot = speedyUser('depot');
    $sender = speedyUser();
    $parcel = speedyParcel($sender);
    $url = route('beheer.update', $sender);
    $this->actingAs($depot)->patch($url, ['role' => 'courier', 'region_code' => 'UT', 'is_active' => 1])->assertForbidden();
    $this->actingAs($admin)->get(route('beheer.index'))->assertOk()->assertSee($sender->email);
    $this->patch($url, ['role' => 'courier', 'is_active' => 1])->assertSessionHasErrors('region_code');
    $this->patch($url, ['role' => 'courier', 'region_code' => 'UT', 'is_active' => 0])->assertRedirect(route('beheer.index'));
    $this->assertDatabaseHas('users', ['id' => $sender->id, 'is_active' => 0, 'role' => 'courier', 'region_code' => 'UT']);
    $this->assertDatabaseHas('parcels', ['id' => $parcel->id, 'sender_user_id' => $sender->id]);
});

test('een beheerder nodigt een gebruiker met een geldige rol en rayon uit', function () {
    Notification::fake();
    $admin = speedyUser('admin');
    $data = ['name' => 'Nieuwe koerier', 'email' => ' Uitnodiging@Example.test ', 'role' => 'courier'];

    $this->get(route('beheer.create'))->assertRedirect(route('login'));
    $this->actingAs(speedyUser('depot'))->post(route('beheer.store'), $data)->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->post(route('beheer.store'), $data)->assertRedirect(route('beveiliging'));
    $this->actingAs($admin)->get(route('beheer.create'))->assertOk()->assertSee('Gebruiker toevoegen');
    $this->post(route('beheer.store'), $data)->assertSessionHasErrors('region_code');
    $this->post(route('beheer.store'), $data + ['region_code' => 'UT']);

    $account = User::whereEmail('uitnodiging@example.test')->sole();
    $this->assertDatabaseHas('users', ['id' => $account->id, 'role' => 'courier', 'region_code' => 'UT', 'is_active' => true]);
    $this->post(route('beheer.store'), $data + ['region_code' => 'UT'])->assertSessionHasErrors('email');
    $this->get(route('beheer.edit', $account))->assertOk()
        ->assertSee('Account actief')->assertSee('E-mail te bevestigen')->assertSee('2FA uit');
    $this->get(route('beheer.index'))->assertOk()->assertSee(route('beheer.create'), escape: false)
        ->assertSee('2FA actief')->assertSee('E-mail bevestigd');

    $invitation = Notification::sent($account, ResetPassword::class)->sole();
    $this->post(route('logout'));
    $this->get($invitation->toMail($account)->actionUrl)->assertOk()->assertSee('Kies een nieuw wachtwoord');
    $credentials = [
        'email' => $account->email, 'token' => $invitation->token,
        'password' => 'KoerierTestcode42', 'password_confirmation' => 'KoerierTestcode42',
    ];
    $this->post(route('password.update'), array_replace($credentials, ['token' => 'ongeldig']))
        ->assertSessionHasErrors('email');
    expect($account->fresh()->hasVerifiedEmail())->toBeFalse();
    $this->post(route('password.update'), $credentials)->assertSessionHasNoErrors();
    $this->post(route('password.update'), $credentials)->assertSessionHasErrors('email');
    expect($account->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->post(route('login.store'), ['email' => $account->email, 'password' => $credentials['password']])->assertRedirect();
    $this->get(route('koerier.index'))->assertRedirect(route('beveiliging'));
});

test('een account blijft beschikbaar voor uitnodiging zodra mailverzending aanstaat', function () {
    Notification::fake();
    config(['mail.default' => 'log']);
    $admin = speedyUser('admin');
    $this->actingAs($admin)->post(route('beheer.store'), [
        'name' => 'Nieuwe klant', 'email' => 'later@example.test', 'role' => 'customer',
    ])->assertSessionHas('warning');
    $account = User::whereEmail('later@example.test')->sole();
    Notification::assertNothingSent();
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $account->email]);
    $this->get(route('beheer.edit', $account))->assertOk()->assertSee('Uitnodiging versturen');

    config(['mail.default' => 'array']);
    $this->post(route('beheer.invite', $account))->assertSessionHas('success', 'De uitnodiging is verstuurd.');
    $this->post(route('beheer.invite', $account))->assertSessionHas('warning');
    Notification::assertSentToTimes($account, ResetPassword::class, 1);
    $this->post(route('beheer.invite', $admin))->assertNotFound();

    $pending = speedyUser(attributes: ['two_factor_confirmed_at' => null, 'is_active' => false]);
    $this->get(route('beheer.edit', $pending))->assertOk()
        ->assertSee('Gedeactiveerd')->assertSee('2FA te bevestigen')->assertDontSee('Uitnodiging versturen');
});

test('extra rollen geven één account toegang tot de vier werkruimtes en het pakketproces', function () {
    $account = speedyUser('admin');
    $account->roleGrants()->createMany([
        ['role' => 'customer'],
        ['role' => 'depot'],
        ['role' => 'courier', 'region_code' => 'UT'],
    ]);
    $parcel = speedyParcel($account);
    DB::table('parcel_details')->insert([
        'parcel_id' => $parcel->id, 'registered_by' => $account->id, 'weight_grams' => 750,
        'length_cm' => 30, 'width_cm' => 20, 'height_cm' => 12, 'parcel_type' => 'standaard',
        'recipient_latitude' => 52.08, 'recipient_longitude' => 5.13,
    ]);

    $this->actingAs(speedyUser('admin'))->get(route('koerier.index'))->assertForbidden();
    $this->get(route('klant.index'))->assertForbidden();
    $this->get(route('distributie.index'))->assertForbidden();

    $this->actingAs($account)->get(route('beheer.index', ['rol' => 'courier']))->assertOk()
        ->assertSee($account->email)->assertSee('Mijn zendingen')->assertSee('Distributie')->assertSee('Bezorglijst');
    $this->get(route('klant.index'))->assertOk()->assertSee($parcel->displayCode());
    $this->get(route('distributie.index'))->assertOk()->assertSee($parcel->displayCode());
    $this->get(route('koerier.index'))->assertOk()->assertSee('Utrecht')->assertDontSee($parcel->displayCode());
    $this->get(route('pakket.create'))->assertOk()->assertDontSee('name="sender_email"', escape: false);
    $this->get(route('pakket.create', ['namens_klant' => 1]))->assertOk()->assertSee('name="sender_email"', escape: false);
    $this->post(route('pakket.store'), ['namens_klant' => 1])->assertSessionHasErrors('sender_email');

    $qr = app(ParcelScan::class)->signedUrl($parcel);
    $confirm = route('pakket.bevestigen', $parcel);
    $this->post(route('koerier.scan'), ['scan' => $qr])->assertForbidden();
    foreach ([2, 3] as $step) {
        $this->post($confirm, ['step' => $step])->assertSessionHasNoErrors();
    }
    $this->assertDatabaseHas('parcel_checkpoints', ['parcel_id' => $parcel->id, 'step' => 2, 'actor_id' => $account->id, 'method' => 'web']);
    $this->get(route('pakket.show', $parcel))->assertOk()->assertSee($account->name);
    $this->post($confirm, ['step' => 4, 'courier_id' => $account->id])->assertSessionHasErrors('scan');
    $this->post($confirm, ['step' => 4, 'courier_id' => $account->id, 'scan' => $qr])->assertSessionHasNoErrors();
    foreach ([5, 6, 7, 8] as $step) {
        $this->post($confirm, ['step' => $step, 'scan' => $qr])->assertSessionHasNoErrors();
    }
    $this->post($confirm, ['step' => 9, 'sorting_bin' => 'UT-01', 'scan' => $qr])->assertSessionHasNoErrors();
    $this->post($confirm, ['step' => 10, 'courier_id' => $account->id, 'scan' => $qr])->assertSessionHasNoErrors();

    $this->get(route('koerier.index'))->assertOk()->assertSee($parcel->displayCode());
    $this->post(route('koerier.scan'), ['scan' => $qr])->assertRedirect(route('pakket.show', $parcel));
    $this->post($confirm, ['step' => 11, 'scan' => $qr])->assertSessionHasNoErrors();
    $this->post($confirm, ['step' => 12, 'outcome' => 'ontvanger', 'scan' => $qr])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('parcel_events', ['parcel_id' => $parcel->id, 'stage' => 5, 'method' => 'qr', 'actor_id' => $account->id]);
});

test('RouteXL zet de eigen bezorglijst in volgorde met anonieme stopnamen', function () {
    config([
        'speedypackage.routexl.username' => 'test-user',
        'speedypackage.routexl.password' => 'test-wachtwoord',
        'speedypackage.depot_latitude' => '52.09',
        'speedypackage.depot_longitude' => '5.11',
    ]);
    $sender = speedyUser();
    $depot = speedyUser('depot');
    $courier = speedyUser('courier', 'UT');
    $older = speedyParcel($sender);
    $newer = speedyParcel($sender, '0123456789ABCDEG');
    foreach ([$older, $newer] as $parcel) {
        speedyHandoff($parcel, $depot, $courier);
        DB::table('parcel_details')->insert([
            'parcel_id' => $parcel->id, 'registered_by' => $sender->id, 'weight_grams' => 750,
            'length_cm' => 20, 'width_cm' => 10, 'height_cm' => 5, 'parcel_type' => 'standaard',
            'recipient_latitude' => 52.09, 'recipient_longitude' => 5.12 + $parcel->id / 100,
        ]);
    }

    Http::preventStrayRequests();
    Http::fake(['https://api.routexl.com/tour/' => Http::response([
        'feasible' => true,
        'route' => [
            0 => ['name' => 'depot-start'],
            1 => ['name' => 'stop-2'],
            2 => ['name' => 'stop-1'],
            3 => ['name' => 'depot-eind'],
        ],
    ])]);

    $this->actingAs($courier)->post(route('koerier.route'))->assertRedirect(route('koerier.index'));
    Http::assertSent(function ($request): bool {
        $locations = json_decode($request->data()['locations'], true, flags: JSON_THROW_ON_ERROR);

        return $request->method() === 'POST' && array_column($locations, 'address') === ['depot-start', 'stop-1', 'stop-2', 'depot-eind'] &&
            array_keys($locations[1]) === ['address', 'lat', 'lng'];
    });
    $this->get(route('koerier.index'))->assertOk()->assertSeeInOrder([$newer->displayCode(), $older->displayCode()]);
});

test('de NDW-import koppelt een wegtraject aan de juiste rayons en bewaart het resultaat bij uitval', function () {
    $courier = speedyUser('courier', 'UT');
    $coordinateSets = [
        'PV26' => [4.8, 51.9, 5.1, 52.3],
        'PV27' => [5.1, 51.9, 5.6, 52.3],
    ];
    $features = [];
    foreach (range(20, 31) as $id) {
        $code = 'PV'.$id;
        [$left, $bottom, $right, $top] = $coordinateSets[$code] ?? [7.0, 53.0, 7.5, 53.5];
        $features[] = [
            'type' => 'Feature', 'properties' => ['identificatie' => $code],
            'geometry' => ['type' => 'Polygon', 'coordinates' => [[
                [$left, $bottom], [$right, $bottom], [$right, $top], [$left, $top], [$left, $bottom],
            ]]],
        ];
    }
    $publication = now()->toIso8601String();
    $later = now()->addMinute()->toIso8601String();
    $xml = fn (string $at, string $records) => '<d2:root xmlns:d2="urn:datex" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        .'<d2:payload xsi:type="d2:SituationPublication"><d2:publicationTime>'.$at.'</d2:publicationTime>'.$records.'</d2:payload></d2:root>';
    $record = <<<'XML'
        <d2:situation id="S1">
          <d2:situationRecord id="R1" xsi:type="d2:RoadOrCarriagewayOrLaneManagement">
            <d2:roadOrCarriagewayOrLaneManagementType>carriagewayClosures</d2:roadOrCarriagewayOrLaneManagementType>
            <d2:locationReference><d2:roadNumber>A2</d2:roadNumber><d2:gmlLineString><d2:posList>52.1 4.9 52.1 5.4</d2:posList></d2:gmlLineString></d2:locationReference>
            <d2:impact><d2:delays><d2:delayTimeValue>120</d2:delayTimeValue></d2:delays></d2:impact>
          </d2:situationRecord>
        </d2:situation>
        XML;
    Http::preventStrayRequests();
    Http::fake([
        'https://api.pdok.nl/kadaster/brk-bestuurlijke-gebieden/ogc/v1/collections/provinciegebied/items*' => Http::response(['features' => $features]),
        'https://opendata.ndw.nu/actueel_beeld.xml.gz' => Http::sequence()
            ->push(gzencode($xml($publication, $record)))
            ->push('<html>Storing</html>')
            ->push(gzencode($xml($later, ''))),
    ]);

    $this->artisan('speedypackage:verkeer')->assertSuccessful();
    $notice = DB::table('traffic_notices')->sole();
    $this->assertDatabaseHas('traffic_notice_regions', ['notice_id' => $notice->id, 'region_code' => 'UT']);
    $this->assertDatabaseHas('traffic_notice_regions', ['notice_id' => $notice->id, 'region_code' => 'NH']);
    $this->actingAs($courier)->get(route('koerier.verkeer'))->assertOk()
        ->assertSee('Afsluiting')->assertSee('A2')->assertSee('2 min. vertraging');

    $this->artisan('speedypackage:verkeer')->assertFailed();
    $this->assertDatabaseHas('traffic_notices', ['id' => $notice->id, 'is_active' => true]);
    $this->artisan('speedypackage:verkeer')->assertSuccessful();
    $this->assertDatabaseHas('traffic_notices', ['id' => $notice->id, 'is_active' => false]);
});
