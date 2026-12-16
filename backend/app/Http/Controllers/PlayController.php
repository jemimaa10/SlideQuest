<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlayRequest;
use App\Models\Deck;
use App\Models\Play;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pick a map, start a game on a deck and show it: the Godot game runs in the page. */
class PlayController extends Controller
{
    /** Practice: replay only the slides missed in a finished game. */
    public function practice(Request $request, Play $play): RedirectResponse
    {
        abort_unless($play->isFinished() && $play->deck->canBePlayedBy($request->user()), 404);
        $slides = $play->missedSlides();
        if ($slides === []) {
            return back()->with('status', __('app.practice.nothing'));
        }
        $practice = $play->deck->plays()->create([
            'user_id' => $request->user()->id,
            'map' => $play->map,
            'practice' => true,
            'focus_slides' => $slides,
            'status' => Play::PLAYING,
        ]);

        return redirect()->route('plays.show', $practice);
    }

    /** Choose the map to play the deck in. */
    public function create(Request $request, Deck $deck): View
    {
        abort_unless($deck->isPlayable(), 409, __('app.play.not_playable'));

        // the map played last time is picked already (if it is still on offer)
        $last = $request->user()->plays()->latest('id')->value('map');

        return view('plays.create', [
            'deck' => $deck,
            'maps' => config('slidequest.maps'),
            'chosen' => array_key_exists((string) $last, config('slidequest.maps')) ? $last : config('slidequest.default_map'),
        ]);
    }

    public function store(StorePlayRequest $request, Deck $deck): RedirectResponse
    {
        abort_unless($deck->isPlayable(), 409, __('app.play.not_playable'));

        $play = $deck->plays()->create([
            'user_id' => $request->user()->id,
            'map' => $request->input('map'),
            'status' => Play::PLAYING,
        ]);
        $request->session()->put('last_play_id', $play->id);

        return redirect()->route('plays.show', $play);
    }

    public function show(Play $play): View|RedirectResponse
    {
        if ($play->isFinished()) {
            return redirect()->route('history.show', $play);
        }
        if ($play->isExpired()) {
            // the game would refuse this old token: back to the deck, which offers
            // Play when it can still be played
            return redirect()->route('decks.show', $play->deck_id)->with('status', __('app.play.expired'));
        }
        $play->load('deck');

        return view('plays.show', [
            'play' => $play,
            'gameUrl' => asset('game/index.html').'?'.http_build_query(['play' => $play->token, 'map' => $play->map, 'lang' => app()->getLocale()]),
            'gameBuilt' => file_exists(public_path('game/index.html')),
            'tips' => self::tips($play->deck->items()),
        ]);
    }

    /**
     * A few facts from the deck to read while the game loads.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return list<string>
     */
    private static function tips(array $items): array
    {
        $tips = [];
        foreach ($items as $item) {
            $tip = match ($item['type'] ?? '') {
                'definition' => isset($item['term'], $item['definition']) ? "{$item['term']}: {$item['definition']}" : null,
                'mcq' => isset($item['question'], $item['answer']) ? "{$item['question']} → {$item['answer']}" : null,
                default => null,
            };
            if ($tip !== null && mb_strlen($tip) <= 220) {
                $tips[] = $tip;
            }
        }
        shuffle($tips);

        return array_slice($tips, 0, 12);
    }
}
