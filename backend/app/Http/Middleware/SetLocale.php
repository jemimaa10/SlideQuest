<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the language for this request: the one chosen in the session (the ID / EN
 * switch), else the one saved in the user's profile, else APP_LOCALE.
 */
class SetLocale
{
    public const LOCALES = ['id', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('locale')
            ?? $request->user()?->profile?->locale
            ?? config('app.locale');

        App::setLocale(in_array($locale, self::LOCALES, true) ? $locale : config('app.fallback_locale'));

        return $next($request);
    }
}
