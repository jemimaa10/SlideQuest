<?php

use App\Http\Controllers\DeckController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DeckController::class, 'index'])->name('decks.index');
Route::post('/decks', [DeckController::class, 'store'])->name('decks.store');
Route::get('/decks/{deck}', [DeckController::class, 'show'])->name('decks.show');
Route::put('/decks/{deck}', [DeckController::class, 'update'])->name('decks.update');
Route::post('/decks/{deck}/unpublish', [DeckController::class, 'unpublish'])->name('decks.unpublish');
Route::post('/decks/{deck}/retry', [DeckController::class, 'retry'])->name('decks.retry');
Route::delete('/decks/{deck}', [DeckController::class, 'destroy'])->name('decks.destroy');
