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
    private const EXPIRED = 'This game is too old. Start a new one from the deck.';

    /** The game pack to play, in the format of the game's data/sample_pack.json. */
    public function show(Play $play): JsonResponse
    {
        abort_if($play->isFinished(), 410, 'This game is already finished.');
        abort_if($play->isExpired(), 410, self::EXPIRED);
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
        abort_if($play->isExpired(Play::FINISH_GRACE_HOURS), 410, self::EXPIRED);
        // touch() saves even when nothing changed: every save starts SAVED_OPEN_DAYS over
        $play->fill(['progress' => $request->safe()->only(['done', 'results', 'used', 'modes', 'cell'])])->touch();

        return response()->json(['saved' => true]);
    }

    public function finish(FinishPlayRequest $request, Play $play): JsonResponse
    {
        abort_if($play->isFinished(), 409, 'This game is already finished.');
        // a game that loaded in time may take a while to play: give it extra time to save
        abort_if($play->isExpired(Play::FINISH_GRACE_HOURS), 410, self::EXPIRED);

        // only the validated keys of each row are kept; finish() is false when
        // another request finished the play in the meantime
        $saved = $play->finish((int) $request->validated('correct'), (int) $request->validated('total'), $request->validated('results', []));
        abort_unless($saved, 409, 'This game is already finished.');

        return response()->json([
            'stars' => $play->stars,
            'history_url' => route('history.show', $play),
        ]);
    }
}
