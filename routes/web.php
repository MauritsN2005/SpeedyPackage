<?php

/*
 * Hier staan de webadressen. Per route staat welke controller de aanvraag afhandelt.
 */

use App\Http\Controllers\Auth\SecurityController;
use App\Http\Controllers\Beheer\UserController;
use App\Http\Controllers\Distributie\DepotController;
use App\Http\Controllers\Klant\ParcelController;
use App\Http\Controllers\Koerier\CourierController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::get('/beveiliging', SecurityController::class)->middleware(['auth', 'verified', 'password.confirm'])->name('beveiliging');

// Voor de werkruimtes zijn een ingelogd account, bevestigd e-mailadres en 2FA nodig.
Route::middleware(['auth', 'verified', '2fa'])->group(function (): void {
    Route::get('/dashboard', fn (Request $request) => redirect()->route($request->user()->dashboardRoute()))->name('dashboard');

    // Een klant kan zijn zendingen volgen, bezorggegevens aanpassen en een retour starten.
    Route::middleware('role:customer')->group(function (): void {
        Route::get('/zendingen', [ParcelController::class, 'index'])->name('klant.index');
        Route::get('/volgen', [ParcelController::class, 'track'])->middleware('throttle:20,1')->name('klant.volgen');
        Route::get('/pakketten/{parcel}/retourbon', [ParcelController::class, 'returns'])->name('pakket.retour');
        Route::post('/pakketten/{parcel}/retour', [ParcelController::class, 'requestReturn'])
            ->middleware('throttle:10,1')->name('pakket.retour.aanvragen');
        Route::patch('/pakketten/{parcel}/bezorggegevens', [ParcelController::class, 'preferences'])->name('pakket.voorkeuren');
    });

    // Klanten en distributie kunnen zoeken naar adressen, een pakket aanmelden en een etiket openen.
    Route::middleware('role:customer,depot')->group(function (): void {
        Route::get('/pakketten/aanmelden', [ParcelController::class, 'create'])->name('pakket.create');
        Route::post('/pakketten', [ParcelController::class, 'store'])->middleware('throttle:12,1')->name('pakket.store');
        Route::post('/adressen/zoeken', [ParcelController::class, 'addresses'])->middleware('throttle:30,1')->name('adressen.zoeken');
        Route::get('/pakketten/{parcel}/etiket', [ParcelController::class, 'label'])->name('pakket.etiket');
    });

    // De pakketpagina is gedeeld. De controller en policy controleren toegang per pakket.
    Route::get('/pakketten/{parcel}', [ParcelController::class, 'show'])->name('pakket.show');
    Route::get('/scan/{versie}/{parcel}', [ParcelController::class, 'scanLink'])
        ->whereNumber('versie')->middleware('signed:relative')->name('pakket.scan');
    Route::post('/pakketten/{parcel}/bevestigen', [ParcelController::class, 'confirm'])->middleware('throttle:40,1')->name('pakket.bevestigen');
    Route::post('/pakketten/{parcel}/afwijking', [ParcelController::class, 'incident'])->middleware(['role:depot,courier', 'throttle:20,1'])->name('pakket.afwijking');

    // Distributie gebruikt deze routes voor de scanlijst en het afhandelen van afwijkingen.
    Route::prefix('distributie')->name('distributie.')->middleware('role:depot')->group(function (): void {
        Route::get('/', [DepotController::class, 'index'])->name('index');
        Route::post('/scannen', [ParcelController::class, 'scan'])->middleware('throttle:40,1')->name('scan');
        Route::post('/pakketten/{parcel}/afwijkingen/{issue}/afhandelen', [ParcelController::class, 'resolveIncident'])
            ->whereNumber('issue')->name('afhandelen');
    });

    // De koerier krijgt routes voor de bezorglijst, scans en de verkeersfilters.
    Route::prefix('koerier')->name('koerier.')->middleware('role:courier')->group(function (): void {
        Route::get('/', [CourierController::class, 'index'])->name('index');
        Route::post('/scannen', [ParcelController::class, 'scan'])->middleware('throttle:40,1')->name('scan');
        Route::get('/verkeer', [CourierController::class, 'traffic'])->name('verkeer');
        Route::post('/verkeer', [CourierController::class, 'filterTraffic'])->middleware('throttle:10,1')->name('verkeer.filter');
        Route::post('/verkeer/vernieuwen', [CourierController::class, 'refreshTraffic'])
            ->middleware('throttle:4,1,ndw-refresh')->name('verkeer.vernieuwen');
        Route::post('/verkeer/planning', [CourierController::class, 'refreshPlanning'])
            ->middleware('throttle:4,1,ndw-planning')->name('verkeer.planning');
        Route::get('/verkeer/verversstatus', [CourierController::class, 'trafficRefreshStatus'])->name('verkeer.verversstatus');
        Route::post('/traject', [CourierController::class, 'loadTrack'])->middleware('throttle:10,1')->name('traject.store');
        Route::delete('/traject', [CourierController::class, 'clearTrack'])->name('traject.destroy');
    });

    // Alleen de beheerder kan gebruikers aanmaken, uitnodigen en aanpassen.
    Route::prefix('beheer')->name('beheer.')->middleware('role:admin')->group(function (): void {
        Route::get('/gebruikers', [UserController::class, 'index'])->name('index');
        Route::get('/gebruikers/nieuw', [UserController::class, 'create'])->name('create');
        Route::post('/gebruikers', [UserController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/gebruikers/{account}', [UserController::class, 'edit'])->name('edit');
        Route::patch('/gebruikers/{account}', [UserController::class, 'update'])->name('update');
        Route::post('/gebruikers/{account}/uitnodiging', [UserController::class, 'invite'])->middleware('throttle:10,1')->name('invite');
    });
});
