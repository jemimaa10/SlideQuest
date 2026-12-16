<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeckController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PlayController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// Language switch (ID / EN), for guests and users alike
Route::get('/locale/{locale}', LocaleController::class)->whereIn('locale', ['id', 'en'])->name('locale.switch');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->name('register.store');
    // log in with Google: off to Google, and back
    Route::get('/auth/google', [GoogleController::class, 'redirect'])->name('google.redirect');
    Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('google.callback');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    // Decks: upload, review, delete. owner:deck turns away anyone else's deck.
    Route::resource('decks', DeckController::class)->except(['edit'])->middleware('owner:deck');
    Route::middleware('owner:deck')->group(function () {
        Route::post('/decks/{deck}/retry', [DeckController::class, 'retry'])->name('decks.retry');
        Route::get('/decks/{deck}/play', [PlayController::class, 'create'])->name('plays.create');
        Route::post('/decks/{deck}/play', [PlayController::class, 'store'])->name('plays.store');
    });

    Route::middleware('owner:play')->group(function () {
        Route::get('/play/{play}', [PlayController::class, 'show'])->name('plays.show');
        Route::get('/history/{play}', [HistoryController::class, 'show'])->name('history.show');
        Route::delete('/history/{play}', [HistoryController::class, 'destroy'])->name('history.destroy');
    });
    Route::get('/history', [HistoryController::class, 'index'])->name('history.index');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
});
