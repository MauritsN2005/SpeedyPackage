<?php

/*
 * Deze tests lopen door de belangrijkste schermen en handelingen heen met een eigen oefendatabase.
 */

use App\Models\BillingClient;
use App\Models\Parcel;
use App\Models\User;
use App\Services\Pakketten\ParcelScan;
use App\Services\Verkeer\ProvinceMatcher;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PragmaRX\Google2FA\Google2FA;

uses(LazilyRefreshDatabase::class);

// Hier maak ik snel een testaccount met de rol, het rayon en de instellingen die een test nodig heeft.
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

// Deze helper zet een fictief pakket klaar zodat elke test met dezelfde basis begint.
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

// Met deze helper zet ik een pakket in de bezorglijst van de gekozen koerier.
function speedyHandoff(Parcel $parcel, User $depot, User $courier): void
{
    foreach ([2 => 'Distributiecentrum', 3 => 'UT-01', 4 => 'Utrecht'] as $stage => $location) {
        $parcel->events()->create([
            'stage' => $stage, 'actor_id' => $depot->id, 'method' => 'handmatig', 'location_label' => $location,
            'courier_id' => $stage === 4 ? $courier->id : null,
        ]);
    }
}

// Voor deze proef geeft PDOK een oefenadres terug. Daarna kan ik controleren of aanmelding, etiket en
// volgmail bij elkaar passen.
test('registratie gebruikt bevestigde adressen en stuurt een volgmail met een etiket', function () {
    $sender = speedyUser();
    $recipient = speedyUser();
    $this->actingAs($sender);
    $form = $this->get(route('pakket.create'))->assertOk();
    $form->assertSee('name="sender_company_choice"', escape: false)->assertSee('Ander bedrijf');
    $form->assertSee('value="PolderFiets" data-contact="Magazijn" data-postcode="9712 KN"', escape: false);
    $form->assertSee('data-house-number="1"', escape: false);
    $form->assertSee('value="1" selected>Ja', escape: false)->assertDontSee('name="is_letterbox"', escape: false);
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
        'sender_company_choice' => 'anders', 'sender_company_other' => 'Voorbeeldwinkel & Co',
        'recipient_name' => 'Ontvanger', 'recipient_email' => $recipient->email,
        'recipient_postcode' => '3581 WX', 'recipient_house_number' => '10A-BS', 'recipient_address' => $recipientChoice,
        'weight_grams' => 2000, 'length_cm' => '3.2', 'width_cm' => 38, 'height_cm' => '26.5', 'parcel_type' => 'breekbaar',
        'is_letterbox' => '0',
    ];
    $this->post(route('pakket.store'), array_replace($data, ['recipient_house_number' => '11']))
        ->assertSessionHasErrors('recipient_address');
    $this->post(route('pakket.store'), array_replace($data, ['sender_company_other' => '']))
        ->assertSessionHasErrors('sender_company_other');
    expect(Parcel::count())->toBe(0);

    $response = $this->post(route('pakket.store'), $data);
    $parcel = Parcel::sole();
    $response->assertRedirect(route('pakket.show', $parcel));
    Http::assertSentCount(2);
    expect($parcel->region_code)->toBe('UT')->and($parcel->recipient_house_number)->toBe('10A-BS');
    expect($parcel->sender_company)->toBe('Voorbeeldwinkel & Co');
    $this->assertDatabaseHas('parcel_details', [
        'parcel_id' => $parcel->id, 'weight_grams' => 2000, 'parcel_type' => 'breekbaar',
        'is_letterbox' => true, 'requires_signature' => true,
    ]);
    $this->assertDatabaseHas('parcel_recipients', ['parcel_id' => $parcel->id, 'user_id' => $recipient->id]);
    $message = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    expect($message->getTo()[0]->getAddress())->toBe($recipient->email)
        ->and($message->getTextBody())->toContain($parcel->displayCode(), route('klant.volgen', ['code' => $parcel->tracking_code]))
        ->not->toContain('/scan/');
    $this->get(route('pakket.show', $parcel))->assertOk()->assertSee(['<Afzender>', 'Voorbeeldwinkel & Co'])
        ->assertDontSee('<Afzender>', escape: false)->assertSee('aria-current="step"', escape: false);
    $label = $this->get(route('pakket.etiket', $parcel))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($label->getContent())->toStartWith('%PDF');
    $this->post(route('pakket.store'), array_replace($data, [
        'sender_company_choice' => 'PolderFiets', 'length_cm' => '3.3', 'is_letterbox' => '1', 'requires_signature' => '0',
    ]))->assertSessionHasNoErrors();
    $thicker = Parcel::where('sender_company', 'PolderFiets')->sole();
    $this->assertDatabaseHas('parcel_details', ['parcel_id' => $thicker->id, 'is_letterbox' => false, 'requires_signature' => false]);
    $this->actingAs($recipient)->get(route('klant.volgen', ['code' => $parcel->displayCode()]))
        ->assertRedirect(route('pakket.show', $parcel));
});

// Ik loop de pakketstappen in volgorde door en herhaal er één om de dubbele bevestiging te controleren.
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
    $this->get(route('klant.index', ['status' => 'stap-3']))->assertOk()->assertSee($parcel->displayCode());
    $this->get(route('klant.index', ['status' => 'stap-1']))->assertOk()->assertDontSee($parcel->displayCode());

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
    $this->get(route('distributie.index', ['werk' => 'afgeleverd']))->assertOk()->assertSee('data-status="billing"', escape: false);
    $this->get(route('distributie.index', ['status' => 'buren', 'rayon' => 'UT']))->assertOk()->assertSee($parcel->displayCode());
    $this->get(route('distributie.index', ['status' => 'factureren']))->assertOk()->assertSee($parcel->displayCode());
    $this->actingAs($sender)->get(route('klant.index', ['status' => 'stap-12']))->assertOk()->assertDontSee($parcel->displayCode());
    $this->get(route('klant.index', ['status' => 'buren']))->assertOk()->assertSee($parcel->displayCode());
});

// Bij een afwijking controleer ik zowel de volgende stap op het scherm als de selectie voor facturatie.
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
    $this->get(route('distributie.index', ['status' => 'retour_ontvangen']))->assertOk()->assertSee($parcel->displayCode());
    $this->get(route('distributie.index', ['status' => $returnKind]))->assertOk()->assertDontSee($parcel->displayCode());
    $this->assertDatabaseMissing('parcel_events', ['parcel_id' => $parcel->id, 'stage' => 5]);
    $this->assertDatabaseHas('parcel_overview', ['parcel_id' => $parcel->id, 'billing_status' => 'niet_bezorgd']);
})->with([
    'retour' => ['retour_depot', 'Retour naar distributiecentrum'],
    'niet leverbaar' => ['niet_bezorgbaar', 'Pakket niet leverbaar'],
]);

// De bezorging mag pas doorgaan nadat distributie de melding heeft afgehandeld.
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

// Ik controleer dat het juiste etiket en de toegewezen koerier nodig zijn om het afleverformulier te
// verwerken.
test('de toegewezen koerier legt een afleverbewijs met de ondertekende QR-code vast', function () {
    $depot = speedyUser('depot');
    $courier = speedyUser('courier', 'UT');
    $sender = speedyUser();
    $parcel = speedyParcel($sender);
    speedyHandoff($parcel, $depot, $courier);
    DB::table('parcel_details')->insert([
        'parcel_id' => $parcel->id, 'registered_by' => $sender->id, 'weight_grams' => 750,
        'length_cm' => 20, 'width_cm' => 10, 'height_cm' => 5, 'parcel_type' => 'standaard',
        'recipient_latitude' => 52.09, 'recipient_longitude' => 5.12,
        'is_letterbox' => true, 'requires_signature' => true,
    ]);
    $qr = app(ParcelScan::class)->signedUrl($parcel);

    $this->actingAs($depot)->post(route('distributie.scan'), ['scan' => $qr])
        ->assertRedirect(route('pakket.show', $parcel));
    $this->actingAs(speedyUser('courier', 'UT'))->post(route('koerier.scan'), ['scan' => $qr])
        ->assertForbidden();

    $this->actingAs($courier)->get(route('koerier.index'))->assertOk()
        ->assertSee('Pakket scannen')->assertSee('Foto scannen')
        ->assertSee('Brievenbuspakket ja')->assertSee('Handtekening ja');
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
    $this->get(route('pakket.show', $parcel))->assertOk()
        ->assertSee('Aflevering bevestigen')->assertSee('Handtekening verplicht')->assertSee('Op een andere locatie');
    $delivery = ['step' => 12, 'outcome' => 'andere_locatie', 'scan' => $qr];
    $this->post(route('pakket.bevestigen', $parcel), $delivery)->assertSessionHasErrors('delivery_location');
    $delivery['delivery_location'] = 'Receptie naast de ingang';
    $this->post(route('pakket.bevestigen', $parcel), $delivery)->assertSessionHasErrors('signature');
    $this->post(route('pakket.bevestigen', $parcel), $delivery + ['signature' => 'ongeldig'])->assertSessionHasErrors('signature');
    $this->assertDatabaseMissing('parcel_events', ['parcel_id' => $parcel->id, 'stage' => 5]);
    $signature = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO7+9ugAAAAASUVORK5CYII=';
    $this->post(route('pakket.bevestigen', $parcel), $delivery + ['signature' => $signature])
        ->assertSessionHasNoErrors()->assertRedirect(route('pakket.show', $parcel));

    $this->assertDatabaseHas('parcel_events', ['parcel_id' => $parcel->id, 'actor_id' => $courier->id, 'stage' => 5, 'method' => 'qr']);
    $this->assertDatabaseHas('parcel_delivery_proofs', [
        'parcel_id' => $parcel->id, 'outcome' => 'andere_locatie',
        'delivery_location' => 'Receptie naast de ingang', 'signature' => $signature,
    ]);
    $this->actingAs($depot)->get(route('pakket.show', $parcel))->assertOk()
        ->assertSee(['Afgeleverd op andere locatie', 'Receptie naast de ingang', 'Handtekening bij aflevering', 'Pakket kan gefactureerd worden']);
    $this->post(route('pakket.afwijking', $parcel), ['scan' => $qr, 'kind' => 'verkeerde_scan', 'note' => 'Aflevering controleren'])
        ->assertSessionHasNoErrors();
    $this->get(route('distributie.index', ['werk' => 'afgeleverd']))->assertOk()->assertDontSee('data-status="billing"', escape: false);
    $this->get(route('distributie.index', ['status' => 'factureren']))->assertOk()->assertDontSee($parcel->displayCode());
});

// De test gebruikt hetzelfde pakket vóór en na e-mailbevestiging om de toegangscontrole te zien.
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

// Hier controleer ik het tabblad Ontvangen en daarna de retouraanvraag voor hetzelfde pakket.
test('een pakket voor het eigen bevestigde adres staat onder ontvangen en kan na aflevering retour', function () {
    $customer = speedyUser();
    $other = speedyUser();
    $depot = speedyUser('depot');
    $courier = speedyUser('courier', 'UT');
    $self = speedyParcel($customer, recipientEmail: $customer->email);
    $sent = speedyParcel($customer, '0123456789ABCDEG', $other->email);
    $received = speedyParcel($other, '0123456789ABCDEH', $customer->email);
    $returnUrl = route('pakket.retour.aanvragen', $self);

    $this->actingAs($customer)->get(route('klant.index'))->assertOk()
        ->assertSee($sent->displayCode())->assertDontSee($self->displayCode())->assertDontSee($received->displayCode());
    $this->get(route('klant.index', ['lijst' => 'ontvangen']))->assertOk()
        ->assertSee([$self->displayCode(), $received->displayCode()])->assertDontSee($sent->displayCode());
    $this->post($returnUrl)->assertSessionHasErrors('retour');

    speedyHandoff($self, $depot, $courier);
    $self->events()->create([
        'stage' => 5, 'actor_id' => $courier->id, 'method' => 'qr', 'location_label' => 'Utrecht', 'created_at' => now(),
    ]);
    DB::table('parcel_delivery_proofs')->insert(['parcel_id' => $self->id, 'outcome' => 'buren', 'neighbour_house_number' => '15']);
    $this->actingAs($other)->post($returnUrl)->assertForbidden();
    $this->actingAs($customer)->get(route('klant.index', ['lijst' => 'ontvangen']))
        ->assertOk()->assertSee(['Afgeleverd bij buren', 'Retour aanmelden']);
    $this->post($returnUrl)->assertRedirect(route('pakket.show', $self));
    $this->post($returnUrl)->assertSessionHas('success', 'Dit pakket is al aangemeld voor retour.');
    $issue = DB::table('parcel_incidents')->where('parcel_id', $self->id)->sole();
    expect($issue->kind)->toBe('retour_aangemeld');
    $this->get(route('klant.index', ['lijst' => 'retouren']))->assertOk()
        ->assertSee([$self->displayCode(), 'Retour aangemeld'])->assertDontSee($sent->displayCode());

    $this->actingAs($depot)->get(route('distributie.index', ['werk' => 'retour']))->assertOk()
        ->assertSee($self->displayCode())->assertSee('data-status="billing"', escape: false);
    $this->post(route('distributie.afhandelen', [$self, $issue->id]), ['scan' => $self->displayCode(), 'resolution' => 'In ontvangst genomen'])
        ->assertSessionHasNoErrors();
    $this->actingAs($customer)->get(route('pakket.show', $self))->assertOk()->assertSee('Retour ontvangen in het depot');
});

// Ik probeer de werkruimte met verschillende account- en 2FA-statussen.
test('alleen een actieve gebruiker met bevestigde tweestapsverificatie krijgt toegang', function () {
    app()->setLocale('nl');
    $codeError = 'De beveiligingscode is ongeldig of verlopen. Gebruik de nieuwste code uit je authenticator.';
    $recoveryCodeError = 'De herstelcode is ongeldig of al gebruikt. Probeer een andere herstelcode.';
    $sessionCookie = config('session.cookie');
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('klant.index'))->assertRedirect(route('beveiliging'));
    $this->withSession(['auth.password_confirmed_at' => time()])->from(route('beveiliging'))
        ->post(route('two-factor.enable'))->assertRedirect();
    $secret = decrypt($user->fresh()->two_factor_secret);
    $issuer = config('app.name').' - Klant';
    $qrCodeUrl = $this->getJson(route('two-factor.qr-code'))->assertOk()
        ->assertJsonStructure(['svg', 'url'])->json('url');
    parse_str(parse_url($qrCodeUrl, PHP_URL_QUERY), $qrCodeParameters);
    expect(rawurldecode(parse_url($qrCodeUrl, PHP_URL_PATH)))->toBe('/'.$issuer.':'.$user->email)
        ->and($qrCodeParameters)->toMatchArray(['issuer' => $issuer, 'secret' => $secret]);

    $failedSetup = $this->from(route('beveiliging'))->post(route('two-factor.confirm'), ['code' => '00000'])
        ->assertRedirect(route('beveiliging'))
        ->assertSessionHasErrorsIn('confirmTwoFactorAuthentication', ['code' => $codeError]);
    $setupPage = $this->withCookie($sessionCookie, $failedSetup->getCookie($sessionCookie)->getValue())
        ->get(route('beveiliging'))->assertOk()->assertSee($issuer);
    expect(str_contains($setupPage->getContent(), $codeError))->toBeTrue();
    expect(str_contains($setupPage->getContent(), 'aria-describedby="security-code-error"'))->toBeTrue();
    expect($user->fresh()->two_factor_confirmed_at)->toBeNull();

    $authenticator = new Google2FA;
    $interval = $authenticator->getTimestamp();
    $otp = $authenticator->oathTotp($secret, $interval);
    $this->post(route('two-factor.confirm'), ['code' => $otp])->assertSessionHasNoErrors();
    $this->post(route('logout'))->assertRedirect('/');
    $login = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
    $this->withCookie($sessionCookie, $login->getCookie($sessionCookie)->getValue());
    $this->post(route('two-factor.login.store'), ['code' => $otp])
        ->assertSessionHasErrors(['code' => $codeError]);
    $this->get(route('two-factor.login'))->assertOk()
        ->assertSee($codeError)
        ->assertSeeHtml('aria-describedby="security-code-error"')
        ->assertDontSeeHtml('<li>'.$codeError.'</li>');
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'ongeldige-herstelcode'])
        ->assertSessionHasErrors(['recovery_code' => $recoveryCodeError]);
    $recoveryPage = $this->get(route('two-factor.login'))->assertOk()
        ->assertSee($recoveryCodeError)
        ->assertSeeHtml('aria-describedby="recovery-code-error"');
    expect($recoveryPage->getContent())->toMatch('/<details[^>]*\sopen(?:\s|>)/');

    $this->post(route('two-factor.login.store'), ['code' => $authenticator->oathTotp($secret, $interval + 1)])
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->get(route('klant.index'))->assertOk();
    $user->update(['is_active' => false]);
    $this->actingAs($user->fresh())->get(route('klant.index'))->assertRedirect(route('login'));
    $this->assertGuest();
});

// Het openbare formulier levert alleen een klantaccount op met een nog te bevestigen e-mailadres.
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

// Ik herhaal een aanvraag met dezelfde sleutel en controleer daarna het effect van de
// factuurbevestiging.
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

// Ik controleer wie een account mag wijzigen en of oudere pakketstappen behouden blijven.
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

// Met meerdere gebruikers kan ik zien of de drie filters tegelijk hun werk doen.
test('gebruikers filteren op status samen met de rol en zoekterm', function () {
    $admin = speedyUser('admin');
    $pending = speedyUser('courier', 'UT', ['email_verified_at' => null, 'two_factor_confirmed_at' => null]);
    $active = speedyUser('courier', 'UT');
    $inactive = speedyUser('courier', 'UT', ['is_active' => false]);

    $this->actingAs($admin)->get(route('beheer.index', ['rol' => 'courier', 'status' => '2fa-te-bevestigen']))
        ->assertOk()->assertSee($pending->email)->assertDontSee($active->email);
    $this->get(route('beheer.index', ['status' => 'email-te-bevestigen', 'zoek' => $pending->email]))
        ->assertOk()->assertSee($pending->name)->assertDontSee($active->email);
    $this->get(route('beheer.index', ['status' => 'gedeactiveerd']))->assertOk()
        ->assertSee($inactive->email)->assertDontSee($active->email);
});

// Ik gebruik de testmailer om de uitnodiging te controleren zonder een echt bericht te versturen.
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

// Ook met alleen logging moet het aangemaakte account zichtbaar blijven voor een latere uitnodiging.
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

// Ik test de rolwissels en het pakketproces met één account dat meerdere rechten heeft.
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
    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('beveiliging'))
        ->assertOk()->assertSee(config('app.name').' - Alle rollen');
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

// Twee toegewezen pakketten laten zien welke stop eerst wordt getoond.
test('de bezorglijst en Mijn route tonen de nieuwste toegewezen stops eerst', function () {
    $sender = speedyUser();
    $depot = speedyUser('depot');
    $courier = speedyUser('courier', 'UT');
    $older = speedyParcel($sender);
    $older->forceFill(['created_at' => now()->subDay()])->save();
    $newer = speedyParcel($sender, '0123456789ABCDEG');
    speedyHandoff($older, $depot, $courier);
    speedyHandoff($newer, $depot, $courier);

    $this->actingAs($courier)->withSession(['routevolgorde.'.$courier->id => [$older->tracking_code, $newer->tracking_code]]);
    $this->get(route('koerier.index'))->assertOk()->assertSeeInOrder([$newer->displayCode(), $older->displayCode()])
        ->assertDontSee('RouteXL');
    $this->get(route('koerier.verkeer'))->assertOk()->assertSeeInOrder([$newer->displayCode(), $older->displayCode()])
        ->assertDontSee('Mijn zendingen');
    $this->get(route('koerier.index', ['rayon' => 'UT']))->assertOk()->assertSee($older->displayCode());
    $this->get(route('koerier.index', ['rayon' => 'NH']))->assertOk()->assertDontSee($older->displayCode());
    $this->post('/koerier/route')->assertNotFound();
});

// Ik gebruik oefenmeldingen en simuleer een onbereikbare bron om te zien wat de routepagina bewaart.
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
    $startsAt = now()->subHour();
    $endsAt = now()->addHour();
    $xml = fn (string $at, string $records) => '<d2:root xmlns:d2="urn:datex" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        .'<d2:payload xsi:type="d2:SituationPublication"><d2:publicationTime>'.$at.'</d2:publicationTime>'.$records.'</d2:payload></d2:root>';
    $record = <<<'XML'
        <d2:situation id="S1">
          <d2:situationRecord id="R1" xsi:type="d2:RoadOrCarriagewayOrLaneManagement">
            <d2:roadOrCarriagewayOrLaneManagementType>carriagewayClosures</d2:roadOrCarriagewayOrLaneManagementType>
            <d2:validity><d2:overallStartTime>START</d2:overallStartTime><d2:overallEndTime>END</d2:overallEndTime></d2:validity>
            <d2:locationReference><d2:roadNumber>A2</d2:roadNumber><d2:gmlLineString><d2:posList>52.1 4.7 52.1 5.7</d2:posList></d2:gmlLineString></d2:locationReference>
            <d2:impact><d2:delays><d2:delayTimeValue>120</d2:delayTimeValue></d2:delays></d2:impact>
          </d2:situationRecord>
        </d2:situation>
        XML;
    $record = str_replace(['>START<', '>END<'], ['>'.$startsAt->toIso8601String().'<', '>'.$endsAt->toIso8601String().'<'], $record);
    $far = str_replace(
        ['S1', 'R1', 'A2', 'carriagewayClosures', '52.1 4.7 52.1 5.7'],
        ['S2', 'R2', 'N412', 'carriagewayClosure', '52.25 4.9 52.25 5.08'],
        $record,
    );
    $unnamed = str_replace(
        ['S1', 'R1', '<d2:roadNumber>A2</d2:roadNumber>', 'carriagewayClosures', '52.1 4.7 52.1 5.7'],
        ['S3', 'R3', '', 'laneClosures', '52.2 5.2 52.2 5.4'],
        $record,
    );
    Http::preventStrayRequests();
    Http::fake([
        'https://api.pdok.nl/kadaster/brk-bestuurlijke-gebieden/ogc/v1/collections/provinciegebied/items*' => Http::response(['features' => $features]),
        'https://opendata.ndw.nu/actueel_beeld.xml.gz' => Http::sequence()
            ->push(gzencode($xml($publication, $record.$far.$unnamed)))
            ->push(gzencode($xml($publication, $record.$far.$unnamed)))
            ->push('<html>Storing</html>')
            ->push(gzencode($xml($later, ''))),
    ]);

    $this->artisan('speedypackage:verkeer')->assertSuccessful();
    $notice = DB::table('traffic_notices')->where('external_id', 'R1')->sole();
    $this->assertDatabaseHas('traffic_notice_regions', ['notice_id' => $notice->id, 'region_code' => 'UT']);
    $this->assertDatabaseHas('traffic_notice_regions', ['notice_id' => $notice->id, 'region_code' => 'NH']);
    $this->assertDatabaseHas('traffic_notices', ['external_id' => 'R3', 'road' => null, 'description' => 'Rijstrookafsluiting']);
    $this->actingAs($courier)->get(route('koerier.verkeer'))->assertOk()
        ->assertSee('Afsluiting')->assertSee('A2')->assertSee('N412')->assertSee('2 min. vertraging')
        ->assertDontSee('Een GPX-traject laden')
        ->assertSee('Rijbaanafsluiting')
        ->assertSee($startsAt->copy()->timezone('Europe/Amsterdam')->format('d-m-Y H:i'))
        ->assertSee($endsAt->copy()->timezone('Europe/Amsterdam')->format('d-m-Y H:i'))
        ->assertSee('3 afsluitingsmeldingen ingelezen in heel Nederland.')
        ->assertSee('1 zonder afzonderlijke wegnaam of wegnummer.')
        ->assertSee('Een locatieomschrijving of toelichting kan nog wel doorzoekbaar zijn.');
    $this->post(route('koerier.traject.store'), ['track' => UploadedFile::fake()->createWithContent('leeg.gpx', '<gpx/>')])
        ->assertSessionHasErrors('track');
    $track = UploadedFile::fake()->createWithContent('bezorgtraject.gpx', <<<'XML'
        <gpx xmlns="http://www.topografix.com/GPX/1/1" version="1.1" creator="SpeedyPackage">
            <trk><trkseg><trkpt lat="52.08" lon="5.0"/><trkpt lat="52.12" lon="5.0"/></trkseg></trk>
        </gpx>
        XML);
    $this->post(route('koerier.traject.store'), ['track' => $track])->assertRedirect(route('koerier.verkeer'));
    $this->get(route('koerier.verkeer'))->assertOk()
        ->assertSee('Wegafsluitingen langs je traject')->assertSee('GPX-filter wissen')->assertSee('A2')->assertDontSee('N412');
    $this->delete(route('koerier.traject.destroy'))->assertRedirect(route('koerier.verkeer'));
    $this->get(route('koerier.verkeer'))->assertOk()->assertSee('N412');

    $this->travel(21)->minutes();
    $this->get(route('koerier.verkeer'))->assertOk()->assertSee('data-ndw-auto-refresh', escape: false);
    $this->artisan('speedypackage:verkeer')->assertSuccessful();
    $this->get(route('koerier.verkeer'))->assertOk()
        ->assertDontSee('data-ndw-auto-refresh', escape: false)
        ->assertSee('3 afsluitingsmeldingen ingelezen in heel Nederland.');

    $this->artisan('speedypackage:verkeer')->assertFailed();
    $this->assertDatabaseHas('traffic_notices', ['id' => $notice->id, 'is_active' => true]);
    $this->travel(2)->seconds();
    $this->artisan('speedypackage:verkeer')->assertSuccessful();
    $this->assertDatabaseHas('traffic_notices', ['id' => $notice->id, 'is_active' => false]);
    $this->get(route('koerier.verkeer'))->assertOk()->assertSee('0 afsluitingsmeldingen ingelezen in heel Nederland.');
});

// Verschillende wegen en rayons laten zien welke meldingen in het gefilterde overzicht terechtkomen.
test('Mijn route toont NDW-afsluitingen bij de ingevoerde wegen in het gekozen rayon', function () {
    $courier = speedyUser('courier', 'NH');
    DB::table('traffic_sources')->where('code', 'ndw_actueel')->update(['last_success_at' => now()]);
    $notices = [
        ['Utrechtse afrit dicht', 'A2', 'UT', []],
        ['Wegvak met coördinaten', null, 'UT', [[[5.062, 52.0962]]]],
        ['Tunnel met coördinaten', null, 'UT', [[[5.047, 52.09]]]],
        ['Afsluiting in tegengestelde rijrichting', null, 'UT', [[[5.047, 52.095], [5.047, 52.085]]]],
        ['Kruisende weg zonder wegnaam', null, 'UT', [[[5.0467, 52.09], [5.0467, 52.09], [5.0473, 52.09]]]],
        ['Wegvak buiten de ingevoerde wegen', null, 'UT', [[[5.45, 52.23]]]],
        ['Andere weg met omleiding via A2', 'A12', 'UT', []],
        ['Noord-Hollandse afrit dicht', 'A2', 'NH', []],
        ['Werkvakken op de A2', 'A2', 'UT', [], 'werkzaamheden'],
    ];
    foreach ($notices as $fixture) {
        [$label, $road, $region, $paths] = $fixture;
        $noticeId = DB::table('traffic_notices')->insertGetId([
            'source_code' => 'ndw_actueel',
            'external_id' => $label,
            'kind' => $fixture[4] ?? 'afsluiting',
            'road' => $road,
            'location_label' => $label,
            'description' => 'Verkeersmelding voor de test.',
            'source_updated_at' => now(),
            'last_seen_at' => now(),
            'is_active' => true,
            'location_paths' => $paths !== [] ? json_encode($paths, JSON_THROW_ON_ERROR) : null,
        ]);
        DB::table('traffic_notice_regions')->insert(['notice_id' => $noticeId, 'region_code' => $region]);
    }

    $bounds = [4.8, 51.9, 5.6, 52.3];
    $this->mock(ProvinceMatcher::class)->shouldReceive('boundsFor')->twice()->with('UT')->andReturn($bounds);
    $roadSectionsUrl = config('speedypackage.road_sections_url');
    $addressUrl = config('speedypackage.pdok_url');
    Http::preventStrayRequests();
    Http::fake([
        $roadSectionsUrl.'*' => function ($request) use ($roadSectionsUrl) {
            $cursor = $request->data()['cursor'] ?? null;
            if (str_contains($request['filter'], 'Uitvalstraat')) {
                return Http::response([], 503);
            }

            return Http::response($cursor === null ? [
                'features' => [[
                    'properties' => ['stt_naam' => 'André Voltenlaan', 'wegnummer' => ''],
                    'geometry' => ['type' => 'MultiLineString', 'coordinates' => [[[5.0615, 52.0957], [5.0627, 52.0968]]]],
                ]],
                'links' => [['rel' => 'next', 'href' => $roadSectionsUrl.'?cursor=volgend-wegvak']],
            ] : [
                'features' => [[
                    'properties' => ['wegnummer' => '002', 'wegnr_hmp' => 'A2'],
                    'geometry' => ['type' => 'LineString', 'coordinates' => [[5.047, 52.08], [5.047, 52.10]]],
                ]],
                'links' => [],
            ]);
        },
        $addressUrl.'*' => Http::response(['response' => ['docs' => [[
            'postcode' => '3511AA',
            'huisnummer' => 12,
            'huisletter' => 'A',
            'straatnaam' => 'Teststraat',
            'woonplaatsnaam' => 'Utrecht',
            'provincieafkorting' => 'UT',
            'centroide_ll' => 'POINT(5.120 52.092)',
        ]]]]),
    ]);

    $page = route('koerier.verkeer');
    $filter = route('koerier.verkeer.filter');
    $roads = "a 2, André Voltenlaan\nA002";

    $this->actingAs(speedyUser('customer'))->post($filter, ['rayon' => 'UT', 'wegen' => $roads])->assertForbidden();
    $this->actingAs($courier)->get($page)->assertOk()->assertSee('Mijn route');
    $this->post($filter, ['rayon' => 'UT', 'wegen' => $roads])->assertRedirect($page)
        ->assertSessionHas('koerier.wegen.'.$courier->id, ['rayon' => 'UT', 'wegen' => ['a 2', 'André Voltenlaan']]);
    $this->get($page)->assertOk()
        ->assertSee('Wegafsluitingen bij je gekozen wegen')
        ->assertSee('Utrechtse afrit dicht')
        ->assertSee('Bij André Voltenlaan · Wegvak met coördinaten')
        ->assertSee('Bij a 2 · Tunnel met coördinaten')
        ->assertSee('Bij a 2 · Afsluiting in tegengestelde rijrichting')
        ->assertDontSee('Kruisende weg zonder wegnaam')
        ->assertDontSee('Wegvak buiten de ingevoerde wegen')
        ->assertDontSee('Andere weg met omleiding via A2')
        ->assertDontSee('Noord-Hollandse afrit dicht')
        ->assertDontSee('Werkvakken op de A2');

    Http::assertSent(fn ($request): bool => str_starts_with($request->url(), $roadSectionsUrl)
        && str_contains($request['filter'], "'002'")
        && str_contains($request['filter'], "CASEI('André Voltenlaan')")
        && $request['bbox'] === implode(',', $bounds));
    Http::assertSentCount(2);

    $this->from($page)->post($filter, ['wegen' => $roads, 'postcode' => '3511 aa'])
        ->assertRedirect($page)->assertSessionHasErrors('house_number');
    $this->post($filter, ['rayon' => 'NH', 'wegen' => $roads, 'postcode' => '3511 aa', 'house_number' => '12-A'])
        ->assertRedirect($page)->assertSessionHasNoErrors()
        ->assertSessionHas('koerier.wegen.'.$courier->id, ['rayon' => 'UT', 'wegen' => ['a 2', 'André Voltenlaan']]);
    $this->get($page)->assertOk()->assertSee('Utrechtse afrit dicht')->assertDontSee('Noord-Hollandse afrit dicht');
    Http::assertSent(fn ($request): bool => str_starts_with($request->url(), $addressUrl) && $request['q'] === '3511AA 12A');
    Http::assertSentCount(3);

    $this->post($filter, ['rayon' => 'NH', 'wegen' => 'A2'])->assertRedirect($page);
    $this->get($page)->assertOk()->assertSee('Noord-Hollandse afrit dicht')->assertDontSee('Utrechtse afrit dicht');

    $this->post($filter, ['rayon' => 'UT', 'wegen' => 'A2, Uitvalstraat'])->assertRedirect($page);
    $this->get($page)->assertOk()->assertSee('Utrechtse afrit dicht')
        ->assertSee('De wegvakken van PDOK zijn tijdelijk niet beschikbaar.');
});

// Ik controleer de eigen stops en laat de aparte planning een oefenbestand inlezen.
test('Mijn route toont de eigen stops in het rayon en leest de aparte NDW-planning in', function () {
    $sender = speedyUser();
    $depot = speedyUser('depot');
    $courier = speedyUser('courier', 'UT');
    $courier->roleGrants()->create(['role' => 'customer']);
    $utrecht = speedyParcel($sender);
    $noordHolland = speedyParcel($sender, '0123456789ABCDEG');
    $noordHolland->update(['region_code' => 'NH']);
    $other = speedyParcel($sender, '0123456789ABCDEH');
    speedyHandoff($utrecht, $depot, $courier);
    speedyHandoff($noordHolland, $depot, $courier);
    speedyHandoff($other, $depot, speedyUser('courier', 'UT'));

    $actual = DB::table('traffic_notices')->insertGetId([
        'source_code' => 'ndw_actueel',
        'external_id' => 'actuele-melding',
        'kind' => 'afsluiting',
        'road' => 'A2',
        'location_label' => 'Bestaande actuele afsluiting',
        'description' => 'Rijbaanafsluiting',
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addHour(),
        'source_updated_at' => now(),
        'last_seen_at' => now(),
    ]);
    DB::table('traffic_notice_regions')->insert(['notice_id' => $actual, 'region_code' => 'UT']);
    DB::table('traffic_sources')->where('code', 'ndw_actueel')->update(['last_success_at' => now()]);

    $currentTime = now()->toIso8601String();
    $start = now()->addDays(2)->toIso8601String();
    $outsideWindow = now()->addDays(31)->toIso8601String();
    $record = fn (string $id, string $date, string $label): string => <<<XML
        <d2:situation id="S-$id">
          <d2:situationRecord id="$id">
            <d2:roadOrCarriagewayOrLaneManagementType>roadClosed</d2:roadOrCarriagewayOrLaneManagementType>
            <d2:overallStartTime>$date</d2:overallStartTime>
            <d2:locationReference><d2:roadNumber>A2</d2:roadNumber><d2:locationName>$label</d2:locationName><d2:posList>52.1 5.08 52.1 5.3</d2:posList></d2:locationReference>
          </d2:situationRecord>
        </d2:situation>
        XML;
    $plannedRecords = $record('planning-1', $start, 'Geplande afsluiting bij Maarssen')
        .$record('planning-later', $outsideWindow, 'Afsluiting buiten het planningsvenster');
    $xml = <<<XML
        <d2:root xmlns:d2="urn:datex" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
          <d2:payload xsi:type="d2:SituationPublication">
            <d2:publicationTime>$currentTime</d2:publicationTime>
            $plannedRecords
          </d2:payload>
        </d2:root>
        XML;
    $this->mock(ProvinceMatcher::class)->shouldReceive('match')->once()->with([[[5.08, 52.1], [5.3, 52.1]]])->andReturn(['UT']);
    Http::preventStrayRequests();
    Http::fake(['https://opendata.ndw.nu/planningsfeed_wegwerkzaamheden_en_evenementen.xml.gz' => Http::response(gzencode($xml))]);
    $this->artisan('speedypackage:verkeer', ['--planning' => true])->assertSuccessful();
    $this->assertDatabaseHas('traffic_notices', ['source_code' => 'ndw_planning', 'external_id' => 'planning-1']);
    $this->assertDatabaseMissing('traffic_notices', ['external_id' => 'planning-later']);
    $this->assertDatabaseHas('traffic_notices', ['source_code' => 'ndw_actueel', 'external_id' => 'actuele-melding', 'is_active' => true]);

    $planning = ['weergave' => 'planning'];
    $this->actingAs($courier)->get(route('koerier.verkeer'))->assertOk()
        ->assertSee('Stops in Utrecht')->assertSee($utrecht->displayCode())
        ->assertDontSee($noordHolland->displayCode())->assertDontSee($other->displayCode())
        ->assertSeeHtml('href="'.route('klant.index').'">Mijn zendingen</a>')
        ->assertSee('Bestaande actuele afsluiting')
        ->assertDontSee('Geplande afsluiting bij Maarssen');
    $this->post(route('koerier.verkeer.planning'))->assertRedirect(route('koerier.verkeer', $planning));
    $this->get(route('koerier.verkeer', $planning))->assertOk()
        ->assertSee('Geplande afsluiting bij Maarssen')->assertSee($utrecht->displayCode())
        ->assertDontSee('Bestaande actuele afsluiting');
    $this->post(route('koerier.verkeer.filter', $planning), ['rayon' => 'NH'])
        ->assertRedirect(route('koerier.verkeer', $planning));
    $this->get(route('koerier.verkeer', $planning))->assertOk()
        ->assertSee('Stops in Noord-Holland')->assertSee($noordHolland->displayCode())
        ->assertDontSee($utrecht->displayCode())->assertDontSee('Geplande afsluiting bij Maarssen');
});

// Ik vervang het echte achtergrondproces in de test en controleer of er één taak per bron start.
test('een koerier kan NDW op de achtergrond vernieuwen met één taak per bron', function () {
    $owners = [];
    Process::fake(function (PendingProcess $process) use (&$owners) {
        $owners[] = $process->environment['SPEEDYPACKAGE_NDW_LOCK_OWNER'];

        return Process::result();
    });
    $refreshUrl = route('koerier.verkeer.vernieuwen');
    $statusUrl = route('koerier.verkeer.verversstatus');
    $planning = ['weergave' => 'planning'];
    $this->actingAs(speedyUser('customer'))->post($refreshUrl)->assertForbidden();
    $this->getJson($statusUrl)->assertForbidden();

    $this->actingAs(speedyUser('courier', 'UT'))->post($refreshUrl)
        ->assertRedirect(route('koerier.verkeer', ['vernieuwen' => 1]));
    $this->post($refreshUrl)->assertRedirect(route('koerier.verkeer', ['vernieuwen' => 1]));
    expect($owners)->toHaveCount(1);
    $this->getJson($statusUrl)->assertOk()->assertExactJson(['status' => 'running']);
    $this->get(route('koerier.verkeer', ['vernieuwen' => 1]))->assertOk()
        ->assertSee('De actuele NDW-meldingen worden opgehaald.');

    $this->post(route('koerier.verkeer.planning'))->assertRedirect(route('koerier.verkeer', $planning + ['vernieuwen' => 1]));
    $this->getJson(route('koerier.verkeer.verversstatus', $planning))->assertOk()->assertExactJson(['status' => 'running']);
    expect($owners)->toHaveCount(2);

    Http::preventStrayRequests();
    Http::fake(['https://opendata.ndw.nu/actueel_beeld.xml.gz' => Http::response([], 503)]);
    putenv('SPEEDYPACKAGE_NDW_LOCK_OWNER='.$owners[0]);
    try {
        $this->artisan('speedypackage:verkeer')->assertFailed();
    } finally {
        putenv('SPEEDYPACKAGE_NDW_LOCK_OWNER');
    }

    $this->getJson($statusUrl)->assertOk()->assertExactJson(['status' => 'failed']);
    $this->post($refreshUrl)->assertRedirect(route('koerier.verkeer', ['vernieuwen' => 1]));
    expect($owners)->toHaveCount(3);
    $this->getJson(route('koerier.verkeer.verversstatus', $planning))->assertOk()->assertExactJson(['status' => 'running']);
});
