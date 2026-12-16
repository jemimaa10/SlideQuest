<?php

use App\Support\MinimalPptx;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('slidequest:sample-deck {path=storage/app/sample-stack-and-queue.pptx}', function (string $path) {
    MinimalPptx::write(base_path($path), MinimalPptx::sampleSlides());
    $this->info("Wrote {$path}. Upload it on the decks page to try the pipeline without a real deck.");
})->purpose('Write a small Stack and Queue .pptx for trying the pipeline');

// a copy of the database every night (deploy/start.sh runs the scheduler)
Schedule::command('slidequest:backup')->dailyAt('19:00'); // 02:00 in Jakarta
