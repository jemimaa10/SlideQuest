<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Deck;
use Illuminate\Http\JsonResponse;

/**
 * What the game reads. Only published decks are visible; the pack format is
 * the contract with the game (see data/sample_pack.json there).
 */
class PackController extends Controller
{
    public function index(): JsonResponse
    {
        $decks = Deck::where('status', Deck::PUBLISHED)->latest('published_at')->get();

        return response()->json($decks->map(fn (Deck $deck) => [
            'id' => $deck->id,
            'deck' => $deck->pack['deck'] ?? $deck->title,
            'language' => $deck->pack['language'] ?? 'en',
            'items' => count($deck->items()),
            'published_at' => $deck->published_at?->toIso8601String(),
        ])->values());
    }

    public function show(Deck $deck): JsonResponse
    {
        abort_unless($deck->status === Deck::PUBLISHED, 404);

        return response()->json(['id' => $deck->id] + $deck->pack);
    }
}
