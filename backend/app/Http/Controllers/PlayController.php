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
    /** Choose the map to play the deck in. */
    public function create(Request $request, Deck $deck): View
    {
        abort_unless($deck->isPlayable(), 409, __('app.play.not_playable'));

        return view('plays.create', [
            'deck' => $deck,
            'maps' => config('slidequest.maps'),
            // the map played last time is picked already
            'chosen' => $request->user()->plays()->latest('id')->value('map') ?? config('slidequest.default_map'),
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
        $play->load('deck');

        return view('plays.show', [
            'play' => $play,
            'gameUrl' => asset('game/index.html').'?'.http_build_query(['play' => $play->token, 'map' => $play->map]),
            'gameBuilt' => file_exists(public_path('game/index.html')),
        ]);
    }
}
