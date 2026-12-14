<?php

use App\Support\MinimalPptx;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('slidequest:sample-deck {path=storage/app/sample-stack-and-queue.pptx}', function (string $path) {
    MinimalPptx::write(base_path($path), MinimalPptx::sampleSlides());
    $this->info("Wrote {$path}. Upload it on the decks page to try the pipeline without a real deck.");
})->purpose('Write a small Stack and Queue .pptx for trying the pipeline');
