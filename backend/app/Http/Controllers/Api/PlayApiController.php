<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\FinishPlayRequest;
use App\Http\Requests\SaveProgressRequest;
use App\Models\Play;
use Illuminate\Http\JsonResponse;

/**
 * What the game in the browser calls. The play's secret token (in the game's URL)
 * stands in for the login, so no cookie or CSRF token is needed.
 */
class PlayApiController extends Controller
{
    /** The game pack to play, in the format of the game's data/sample_pack.json. */
    public function show(Play $play): JsonResponse
    {
        abort_if($play->isFinished(), 410, 'This game is already finished.');
        $pack = $play->deck->pack ?? [];
        $items = $pack['items'] ?? [];
        if ($play->practice && ! empty($play->focus_slides)) {
            $items = self::focus($items, $play->focus_slides);
        }

        return response()->json([
            'id' => $play->deck_id,
            'deck' => $pack['deck'] ?? $play->deck->title,
            'language' => $pack['language'] ?? 'en',
            'items' => $items,
            'practice' => $play->practice,
            'player' => $play->user->name,
            'map' => $play->map,
            // a game left halfway carries on from here
            'progress' => $play->progress,
        ]);
    }

    /**
     * The items from the missed slides first; topped up with others so every
     * computer still has something to play.
     */
    private static function focus(array $items, array $slides): array
    {
        $chosen = array_values(array_filter($items, fn ($i) => in_array((int) ($i['slide'] ?? 0), $slides, true)));
        foreach ($items as $item) {
            if (count($chosen) >= 8) {
                break;
            }
            if (! in_array($item, $chosen, true)) {
                $chosen[] = $item;
            }
        }

        return $chosen;
    }

    /** Saved after every computer, so a closed tab or a sleeping phone loses nothing. */
    public function progress(SaveProgressRequest $request, Play $play): JsonResponse
    {
        abort_if($play->isFinished(), 409, 'This game is already finished.');
        $play->update(['progress' => $request->safe()->only(['done', 'results', 'used', 'modes', 'cell'])]);

        return response()->json(['saved' => true]);
    }

    public function finish(FinishPlayRequest $request, Play $play): JsonResponse
    {
        abort_if($play->isFinished(), 409, 'This game is already finished.');
        $play->finish((int) $request->input('correct'), (int) $request->input('total'), $request->input('results', []));

        return response()->json([
            'stars' => $play->stars,
            'history_url' => route('history.show', $play),
        ]);
    }
}
