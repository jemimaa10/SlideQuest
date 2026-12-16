<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\ClassroomController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeckController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PlayController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ShareController;
use Illuminate\Support\Facades\Route;

// Language switch (ID / EN), for guests and users alike
Route::get('/locale/{locale}', LocaleController::class)->whereIn('locale', ['id', 'en'])->name('locale.switch');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:register')->name('register.store');
    // log in with Google: off to Google, and back
    Route::get('/auth/google', [GoogleController::class, 'redirect'])->name('google.redirect');
    Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('google.callback');
    // forgot password: a link by email, then a new password
    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    // Decks: upload, review, delete. owner:deck turns away anyone else's deck.
    Route::resource('decks', DeckController::class)->except(['edit', 'show'])->middleware('owner:deck');
    Route::middleware('owner:deck')->group(function () {
        Route::post('/decks/{deck}/retry', [DeckController::class, 'retry'])->name('decks.retry');
        Route::post('/decks/{deck}/share', [ShareController::class, 'store'])->name('decks.share');
        Route::delete('/decks/{deck}/share', [ShareController::class, 'destroy'])->name('decks.unshare');
        Route::delete('/decks/{deck}/members/{user}', [ShareController::class, 'removeMember'])->name('decks.members.destroy');
    });

    // Playing: the owner, or anyone the deck was shared with (player:deck)
    Route::middleware('player:deck')->group(function () {
        Route::get('/decks/{deck}', [DeckController::class, 'show'])->name('decks.show');
        Route::get('/decks/{deck}/play', [PlayController::class, 'create'])->name('plays.create');
        Route::post('/decks/{deck}/play', [PlayController::class, 'store'])->name('plays.store');
        Route::post('/decks/{deck}/leave', [ShareController::class, 'leave'])->name('decks.leave');
    });
    Route::get('/join/{code}', [ShareController::class, 'join'])->where('code', '[A-Za-z0-9]{6,12}')->name('decks.join');

    Route::middleware('owner:play')->group(function () {
        Route::get('/play/{play}', [PlayController::class, 'show'])->name('plays.show');
        Route::get('/history/{play}', [HistoryController::class, 'show'])->name('history.show');
        Route::delete('/history/{play}', [HistoryController::class, 'destroy'])->name('history.destroy');
        Route::post('/history/{play}/practice', [PlayController::class, 'practice'])->name('plays.practice');
    });
    Route::get('/history', [HistoryController::class, 'index'])->name('history.index');

    // Classes: a lecturer gives decks to a class and sees every student's scores
    Route::get('/classes', [ClassroomController::class, 'index'])->name('classes.index');
    Route::post('/classes', [ClassroomController::class, 'store'])->name('classes.store');
    Route::post('/classes/join', [ClassroomController::class, 'join'])->name('classes.join');
    Route::get('/classes/join/{code}', [ClassroomController::class, 'joinLink'])->where('code', '[A-Za-z0-9]{4,12}')->name('classes.join.link');
    Route::get('/classes/{classroom}', [ClassroomController::class, 'show'])->middleware('can:view,classroom')->name('classes.show');
    Route::post('/classes/{classroom}/leave', [ClassroomController::class, 'leave'])->middleware('can:view,classroom')->name('classes.leave');
    Route::middleware('can:manage,classroom')->group(function () {
        Route::delete('/classes/{classroom}', [ClassroomController::class, 'destroy'])->name('classes.destroy');
        Route::post('/classes/{classroom}/decks', [ClassroomController::class, 'addDeck'])->name('classes.decks.store');
        Route::delete('/classes/{classroom}/decks/{deck}', [ClassroomController::class, 'removeDeck'])->name('classes.decks.destroy');
        Route::delete('/classes/{classroom}/students/{user}', [ClassroomController::class, 'removeStudent'])->name('classes.students.destroy');
        Route::get('/classes/{classroom}/export', [ClassroomController::class, 'export'])->name('classes.export');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');

    Route::middleware('admin')->group(function () {
        Route::get('/admin', AdminController::class)->name('admin');
        Route::post('/admin/backups', [BackupController::class, 'store'])->name('admin.backups.store');
        Route::get('/admin/backups/{name}', [BackupController::class, 'show'])->name('admin.backups.show');
    });
});
