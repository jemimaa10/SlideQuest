<?php

namespace App\Http\Controllers;

use App\Models\Deck;
use App\Models\Play;
use App\Models\User;
use App\Support\Backups;
use Illuminate\View\View;

/** Admin page: how the site is used, and how much of the AI quota goes where. */
class AdminController extends Controller
{
    public function __invoke(): View
    {
        $today = now()->startOfDay();

        return view('admin.index', [
            'stats' => [
                'users' => User::count(),
                'users_today' => User::where('created_at', '>=', $today)->count(),
                'decks' => Deck::count(),
                'decks_today' => Deck::where('created_at', '>=', $today)->count(),
                'ai_decks_today' => Deck::where('updated_at', '>=', $today)->where('extractor', 'like', 'gemini%')->count(),
                'failed' => Deck::where('status', Deck::FAILED)->count(),
                'plays' => Play::finished()->count(),
                'shared' => Deck::whereNotNull('share_code')->count(),
            ],
            'users' => User::withCount(['decks', 'plays' => fn ($q) => $q->finished()])->latest()->paginate(15),
            'decks' => Deck::with('user:id,name,username')->latest()->take(10)->get(),
            'backups' => Backups::all(),
        ]);
    }
}
