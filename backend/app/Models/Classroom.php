<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * A class: its lecturer gives it decks, students join it with the code and play
 * them, and the lecturer sees how every student did on every deck.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $code
 */
class Classroom extends Model
{
    protected $fillable = ['name', 'code'];

    protected static function booted(): void
    {
        static::creating(function (Classroom $classroom) {
            $classroom->code ??= self::newCode();
        });
    }

    public static function newCode(): string
    {
        do {
            $code = Str::upper(Str::random(6));
        } while (self::where('code', $code)->exists());

        return $code;
    }

    /** The lecturer who made the class. */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Many-to-many: the students who joined. */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /** Many-to-many: the decks given to the class. */
    public function decks(): BelongsToMany
    {
        return $this->belongsToMany(Deck::class)->withTimestamps();
    }

    public function isTaughtBy(?User $user): bool
    {
        return $user !== null && $this->user_id === $user->id;
    }

    public function hasStudent(?User $user): bool
    {
        return $user !== null && $this->students()->whereKey($user->id)->exists();
    }

    /**
     * The best finished game (practice not counted) of each student on each deck:
     * [user id][deck id] => Play.
     *
     * @return array<int, array<int, Play>>
     */
    public function bestPlays(): array
    {
        $plays = Play::finished()
            ->where('practice', false)
            ->whereIn('user_id', $this->students()->pluck('users.id'))
            ->whereIn('deck_id', $this->decks()->pluck('decks.id'))
            ->get();

        $best = [];
        foreach ($plays as $play) {
            $current = $best[$play->user_id][$play->deck_id] ?? null;
            if ($current === null || $play->percent() > $current->percent()
                || ($play->percent() === $current->percent() && $play->finished_at < $current->finished_at)) {
                $best[$play->user_id][$play->deck_id] = $play;
            }
        }

        return $best;
    }
}
