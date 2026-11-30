<?php

use App\Models\Parcel;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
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

test('registratie gebruikt bevestigde adressen en stuurt een Track & Trace-mail', function () {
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
        ->and($message->getTextBody())->toContain($parcel->displayCode());
    $this->get(route('pakket.show', $parcel))->assertOk()->assertSee('<Afzender>')->assertDontSee('<Afzender>', escape: false);
    $this->get(route('klant.volgen', ['code' => strtolower(str_replace(' ', '-', $parcel->displayCode()))]))
        ->assertRedirect(route('pakket.show', $parcel));
    $this->actingAs(speedyUser())->get(route('klant.volgen', ['code' => $parcel->tracking_code]))->assertNotFound();
    $this->get(route('pakket.show', $parcel))->assertForbidden();
});

test('een ontvanger kan na e-mailverificatie het eigen pakket volgen', function () {
    $recipient = speedyUser(attributes: ['email_verified_at' => null]);
    $parcel = speedyParcel(speedyUser(), recipientEmail: $recipient->email);
    $this->get(route('pakket.show', $parcel))->assertRedirect(route('login'));
    $this->actingAs($recipient)->get(route('pakket.show', $parcel))->assertRedirect(route('verification.notice'));
    $this->assertDatabaseMissing('parcel_recipients', ['parcel_id' => $parcel->id]);

    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(10), [
        'id' => $recipient->id, 'hash' => sha1($recipient->email),
    ]);
    $this->get($url)->assertRedirect();
    $this->assertDatabaseHas('parcel_recipients', ['parcel_id' => $parcel->id, 'user_id' => $recipient->id]);
    $this->get(route('klant.index', ['lijst' => 'ontvangen']))->assertOk()->assertSee($parcel->displayCode());
    $this->get(route('pakket.show', $parcel))->assertOk()->assertSee('Tijdlijn');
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
