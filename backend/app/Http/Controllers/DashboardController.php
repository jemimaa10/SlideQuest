<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/** Home after login: totals, the latest decks and the latest finished games. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $finished = $user->plays()->finished();

        return view('dashboard', [
            'stats' => [
                'decks' => $user->decks()->count(),
                'plays' => (clone $finished)->count(),
                'average' => (int) round((clone $finished)->where('total', '>', 0)->selectRaw('AVG(100.0 * correct / total) as avg')->value('avg') ?? 0),
                'stars' => (int) (clone $finished)->sum('stars'),
            ],
            'decks' => $user->decks()->with('lastPlay')->latest()->take(5)->get(),
            'plays' => $user->plays()->finished()->with('deck')->latest('finished_at')->take(5)->get(),
            'resume' => $user->plays()->inProgress()->with('deck')->latest('updated_at')->first(),
            'shared' => $user->sharedDecks()->whereNotNull('share_code')->with('user:id,name')->latest('deck_user.created_at')->take(5)->get(),
        ]);
    }
}
