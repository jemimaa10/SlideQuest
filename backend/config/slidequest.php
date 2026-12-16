<?php

return [

    /*
    | Which extractor turns slide text into game items:
    |   gemini     Gemini API (needs GEMINI_API_KEY); falls back to heuristic without a key
    |   heuristic  simple rules, no AI (definitions "X: ...", steps, comparison tables)
    */
    'extractor' => env('SLIDEQUEST_EXTRACTOR', 'gemini'),

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        // Aliases that follow Google's current models. Flash-Lite answers in seconds;
        // Flash is slower and busier, so it only steps in when Flash-Lite keeps
        // failing (busy, out of quota). Pin model names here for results that do not change.
        'model' => env('GEMINI_MODEL', 'gemini-flash-lite-latest'),
        'fallback_model' => env('GEMINI_FALLBACK_MODEL', 'gemini-flash-latest'),
        // 0 = no thinking before answering (much faster). Leave empty to let the model decide.
        'thinking_budget' => env('GEMINI_THINKING_BUDGET', '0') === '' ? null : (int) env('GEMINI_THINKING_BUDGET', '0'),
        // chunks of one deck sent to Gemini at the same time
        'concurrency' => (int) env('GEMINI_CONCURRENCY', 4),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 120),
    ],

    // Slides are sent to the extractor in chunks of about this many characters.
    'chunk_chars' => 6000,

    // The maps a deck can be played in: id (the game's data/maps/<id>.json) =>
    // preview picture. Names and descriptions are in lang/*/app.php, "maps".
    'maps' => [
        'cs_building' => ['image' => 'img/maps/cs_building.jpg'],
        'science_lab' => ['image' => 'img/maps/science_lab.jpg'],
        'library' => ['image' => 'img/maps/library.jpg'],
    ],
    'default_map' => 'cs_building',

    // Each upload and each "generate again" uses the Gemini quota: at most this many
    // uploads per user per day, and this many regenerations per user per hour.
    'daily_upload_limit' => (int) env('SLIDEQUEST_DAILY_UPLOADS', 10),
    'hourly_regenerate_limit' => (int) env('SLIDEQUEST_HOURLY_REGENERATES', 5),

    // A game reported as finished sooner than this after it started is refused
    // (the score comes from the browser, so it gets a few sanity checks).
    'min_play_seconds' => (int) env('SLIDEQUEST_MIN_PLAY_SECONDS', 45),

    // Limits when reading a .pptx. A small upload can unzip to gigabytes,
    // so decks past these are refused with "This deck is too large to read".
    'pptx' => [
        'max_part_bytes' => (int) env('PPTX_MAX_PART_BYTES', 5 * 1024 * 1024),   // one slide, notes or diagram file
        'max_total_bytes' => (int) env('PPTX_MAX_TOTAL_BYTES', 50 * 1024 * 1024), // everything read from one deck
        'max_slides' => (int) env('PPTX_MAX_SLIDES', 300),
    ],

    // Upload limit in kilobytes.
    'max_upload_kb' => 40960, // keep at or below PHP's upload_max_filesize (40M in XAMPP)
];
