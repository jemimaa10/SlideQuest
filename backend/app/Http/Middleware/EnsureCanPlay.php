<?php

namespace App\Http\Middleware;

use App\Models\Deck;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets through the deck's owner and the users it was shared with (alias `player`,
 * used as `player:deck`). Editing a deck still needs `owner:deck`.
 */
class EnsureCanPlay
{
    public function handle(Request $request, Closure $next, string $parameter = 'deck'): Response
    {
        $deck = $request->route($parameter);
        if ($deck instanceof Deck && ! $deck->canBePlayedBy($request->user())) {
            abort(404);
        }

        return $next($request);
    }
}
