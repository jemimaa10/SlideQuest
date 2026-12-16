<?php

namespace App\Http\Controllers;

use App\Models\Play;
use App\Support\Achievements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Decks the user has finished playing, with the score of each game. */
class HistoryController extends Controller
{
    public function index(Request $request): View
    {
        $plays = $request->user()->plays()->finished()
            ->with('deck:id,title,original_name')
            ->latest('finished_at')
            ->paginate(10);

        return view('history.index', ['plays' => $plays]);
    }

    public function show(Play $play): View
    {
        abort_unless($play->isFinished(), 404);
        $play->load('deck');

        return view('history.show', ['play' => $play, 'newBadges' => Achievements::newWith($play)]);
    }

    public function destroy(Play $play): RedirectResponse
    {
        $play->delete();

        return redirect()->route('history.index')->with('status', __('app.history.deleted'));
    }
}
