<?php

use App\Http\Controllers\Auth\SecurityController;
use App\Http\Controllers\Klant\ParcelController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::get('/beveiliging', SecurityController::class)
    ->middleware(['auth', 'verified', 'password.confirm'])->name('beveiliging');

Route::middleware(['auth', 'verified', '2fa', 'role:customer'])->group(function (): void {
    Route::get('/dashboard', fn () => redirect()->route('klant.index'))->name('dashboard');
    Route::get('/zendingen', [ParcelController::class, 'index'])->name('klant.index');
    Route::get('/volgen', [ParcelController::class, 'track'])->middleware('throttle:20,1')->name('klant.volgen');
    Route::get('/pakketten/aanmelden', [ParcelController::class, 'create'])->name('pakket.create');
    Route::post('/pakketten', [ParcelController::class, 'store'])->middleware('throttle:12,1')->name('pakket.store');
    Route::post('/adressen/zoeken', [ParcelController::class, 'addresses'])->middleware('throttle:30,1')->name('adressen.zoeken');
    Route::get('/pakketten/{parcel}', [ParcelController::class, 'show'])->name('pakket.show');
});
