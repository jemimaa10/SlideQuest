<?php

namespace App\Support;

use App\Models\Play;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Badges for playing: worked out from the user's games and decks each time, so
 * nothing is stored and a deleted game simply takes its badge away again.
 */
class Achievements
{
    /** key => emoji shown on the badge. Names and descriptions are in lang/../app.php (badges.*). */
    public const BADGES = [
        'first_game' => '🎮',
        'three_stars' => '⭐',
        'perfect' => '💯',
        'speedy' => '⚡',
        'marathon' => '🏃',
        'explorer' => '🧭',
        'practice' => '🔁',
        'creator' => '📚',
        'sharer' => '🤝',
    ];

    /** A quick game: under this many seconds, with at least two stars. */
    public const SPEEDY_SECONDS = 300;

    public const MARATHON_GAMES = 10;

    public const CREATOR_DECKS = 3;

    /**
     * Every badge with whether the user has it.
     *
     * @return list<array{key: string, icon: string, earned: bool}>
     */
    public static function for(User $user): array
    {
        $earned = self::earned($user);

        return array_map(fn (string $key) => ['key' => $key, 'icon' => self::BADGES[$key], 'earned' => in_array($key, $earned, true)],
            array_keys(self::BADGES));
    }

    /**
     * Badges this game earned: the user has them now but would not without it.
     *
     * @return list<array{key: string, icon: string}>
     */
    public static function newWith(Play $play): array
    {
        $user = $play->user;
        $now = self::earned($user);
        $before = self::earned($user, $play->id);

        return array_values(array_map(fn (string $key) => ['key' => $key, 'icon' => self::BADGES[$key]], array_diff($now, $before)));
    }

    /** @return list<string> */
    public static function earned(User $user, ?int $withoutPlay = null): array
    {
        /** @var Collection<int, Play> $plays */
        $plays = $user->plays()->finished()->when($withoutPlay, fn ($q) => $q->whereKeyNot($withoutPlay))->get();
        $maps = array_keys(config('slidequest.maps'));

        $rules = [
            'first_game' => $plays->isNotEmpty(),
            'three_stars' => $plays->contains(fn (Play $p) => $p->stars >= 3),
            'perfect' => $plays->contains(fn (Play $p) => $p->total > 0 && $p->correct === $p->total),
            'speedy' => $plays->contains(fn (Play $p) => $p->stars >= 2 && $p->finished_at !== null
                && $p->created_at->diffInSeconds($p->finished_at) < self::SPEEDY_SECONDS),
            'marathon' => $plays->count() >= self::MARATHON_GAMES,
            'explorer' => $maps !== [] && array_diff($maps, $plays->pluck('map')->unique()->all()) === [],
            'practice' => $plays->contains(fn (Play $p) => $p->practice),
            'creator' => $user->decks()->count() >= self::CREATOR_DECKS,
            'sharer' => $user->decks()->whereNotNull('share_code')->has('members')->exists(),
        ];

        return array_keys(array_filter($rules));
    }
}
