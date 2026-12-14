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
        // An alias that follows Google's current Flash model. Pin a specific
        // model name here if you need results that do not change.
        'model' => env('GEMINI_MODEL', 'gemini-flash-latest'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 90),
    ],

    // Slides are sent to the extractor in chunks of about this many characters.
    'chunk_chars' => 6000,

    // Upload limit in kilobytes.
    'max_upload_kb' => 40960, // keep at or below PHP's upload_max_filesize (40M in XAMPP)
];
