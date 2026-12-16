<?php

namespace App\Http\Controllers;

use App\Models\Deck;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Sharing a deck with friends or a class: the owner turns on a share code (a link),
 * others join with it and can play the deck and appear on its leaderboard.
 */
class ShareController extends Controller
{
    /** Owner: turn sharing on (a new code each time). */
    public function store(Deck $deck): RedirectResponse
    {
        do {
            $code = Str::upper(Str::random(8));
        } while (Deck::where('share_code', $code)->exists());
        $deck->update(['share_code' => $code]);

        return back()->with('status', __('app.share.on'));
    }

    /** Owner: stop sharing. People who joined can no longer play until it is shared again. */
    public function destroy(Deck $deck): RedirectResponse
    {
        $deck->update(['share_code' => null]);

        return back()->with('status', __('app.share.off'));
    }

    /** Owner: take one person off the deck. */
    public function removeMember(Deck $deck, User $user): RedirectResponse
    {
        $deck->members()->detach($user->id);

        return back()->with('status', __('app.share.removed', ['name' => $user->name]));
    }

    /** Anyone logged in with the link: join the deck. */
    public function join(Request $request, string $code): RedirectResponse
    {
        $deck = Deck::where('share_code', Str::upper($code))->first();
        if ($deck === null || ! $deck->isPlayable()) {
            return redirect()->route('dashboard')->withErrors(['share' => __('app.share.bad_code')]);
        }
        if (! $deck->isOwnedBy($request->user())) {
            $deck->members()->syncWithoutDetaching([$request->user()->id]);
        }

        return redirect()->route('decks.show', $deck)->with('status', __('app.share.joined', ['title' => $deck->title]));
    }

    /** Joined user: leave a shared deck. */
    public function leave(Request $request, Deck $deck): RedirectResponse
    {
        $deck->members()->detach($request->user()->id);

        return redirect()->route('dashboard')->with('status', __('app.share.left', ['title' => $deck->title]));
    }
}
