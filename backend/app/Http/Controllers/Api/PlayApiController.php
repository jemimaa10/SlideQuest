<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\FinishPlayRequest;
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

        return response()->json([
            'id' => $play->deck_id,
            'deck' => $pack['deck'] ?? $play->deck->title,
            'language' => $pack['language'] ?? 'en',
            'items' => $pack['items'] ?? [],
            'player' => $play->user->name,
            'map' => $play->map,
        ]);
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
