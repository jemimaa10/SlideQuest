<?php

namespace App\Http\Controllers;

use App\Models\Deck;
use App\Models\Play;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Start a game on a deck and show it: the Godot game runs in the page. */
class PlayController extends Controller
{
    public function store(Request $request, Deck $deck): RedirectResponse
    {
        abort_unless($deck->isPlayable(), 409, __('app.play.not_playable'));

        $play = $deck->plays()->create(['user_id' => $request->user()->id, 'status' => Play::PLAYING]);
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
            'gameUrl' => asset('game/index.html').'?play='.urlencode($play->token),
            'gameBuilt' => file_exists(public_path('game/index.html')),
        ]);
    }
}
