<?php

use App\Http\Controllers\Api\PackController;
use Illuminate\Support\Facades\Route;

// Read by the game. Only published decks are listed.
Route::get('/packs', [PackController::class, 'index']);
Route::get('/packs/{deck}', [PackController::class, 'show']);
