<?php

use App\Http\Controllers\Api\PlayApiController;
use Illuminate\Support\Facades\Route;

// Called by the game running in the browser; {play:token} finds the play by its token.
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/plays/{play:token}', [PlayApiController::class, 'show'])->name('api.plays.show');
    Route::post('/plays/{play:token}/progress', [PlayApiController::class, 'progress'])->name('api.plays.progress');
    Route::post('/plays/{play:token}/finish', [PlayApiController::class, 'finish'])->name('api.plays.finish');
});
