<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One game played on a deck. Starts as "playing"; the game sends the result and
 * it becomes "finished", which puts it in the user's history.
 *
 * @property int $id
 * @property int $user_id
 * @property int $deck_id
 * @property string $map
 * @property string $token
 * @property string $status
 * @property int $correct
 * @property int $total
 * @property int $stars
 * @property array|null $results
 * @property array|null $progress
 * @property \Illuminate\Support\Carbon|null $finished_at
 */
class Play extends Model
{
    public const PLAYING = 'playing';
    public const FINISHED = 'finished';

    /** The kinds of computer in the game. */
    public const MODES = ['mcq', 'term_match', 'order_up', 'sort', 'boss'];

    /** A game left "playing" this long without saving anything was abandoned: its token no longer works. */
    public const OPEN_HOURS = 12;

    /** A game with saved progress ("carry on later") stays open this long after its last save. */
    public const SAVED_OPEN_DAYS = 7;

    /** Extra time to send the result, so a game loaded just before OPEN_HOURS can still be saved. */
    public const FINISH_GRACE_HOURS = 12;

    protected $fillable = ['user_id', 'deck_id', 'map', 'practice', 'focus_slides', 'token', 'status', 'correct', 'total', 'stars', 'results', 'progress', 'finished_at'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'results' => 'array',
            'progress' => 'array',
            'practice' => 'boolean',
            'focus_slides' => 'array',
            'finished_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Play $play) {
            $play->token ??= Str::random(48);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deck(): BelongsTo
    {
        return $this->belongsTo(Deck::class);
    }

    /** @param  Builder<Play>  $query */
    public function scopeInProgress(Builder $query): void
    {
        $query->where('status', self::PLAYING)->whereNotNull('progress')
            ->where('updated_at', '>=', now()->subDays(self::SAVED_OPEN_DAYS));
    }

    /** Computers already cleared in a game in progress. */
    public function doneCount(): int
    {
        return count($this->progress['done'] ?? []);
    }

    /** @param  Builder<Play>  $query */
    public function scopeFinished(Builder $query): void
    {
        $query->where('status', self::FINISHED);
    }

    /**
     * Slides with something the player got wrong, from the per-computer results.
     *
     * @return list<int>
     */
    public function missedSlides(): array
    {
        $slides = [];
        foreach ($this->results ?? [] as $row) {
            foreach ($row['missed'] ?? [] as $miss) {
                if (isset($miss['slide']) && (int) $miss['slide'] > 0) {
                    $slides[] = (int) $miss['slide'];
                }
            }
        }
        $slides = array_values(array_unique($slides));
        sort($slides);

        return $slides;
    }

    /**
     * What was missed, for the review list: [{text, slide}].
     *
     * @return list<array{text: string, slide: int}>
     */
    public function misses(): array
    {
        $misses = [];
        foreach ($this->results ?? [] as $row) {
            foreach ($row['missed'] ?? [] as $miss) {
                $misses[] = ['text' => (string) ($miss['text'] ?? ''), 'slide' => (int) ($miss['slide'] ?? 0)];
            }
        }

        return $misses;
    }

    /** The map's name in the current language. */
    public function mapName(): string
    {
        // a map that was taken away later shows as the default one
        $map = array_key_exists($this->map, config('slidequest.maps')) ? $this->map : config('slidequest.default_map');

        return __('app.maps.'.$map.'.name');
    }

    public function isFinished(): bool
    {
        return $this->status === self::FINISHED;
    }

    /**
     * Still "playing" but left too long (a closed tab, an old link): OPEN_HOURS after it
     * started, or SAVED_OPEN_DAYS after its last save once it has saved progress.
     * $graceHours extends the limit, for sending the result of a game in progress.
     */
    public function isExpired(int $graceHours = 0): bool
    {
        if ($this->isFinished()) {
            return false;
        }
        $limit = $this->progress !== null
            ? $this->updated_at?->copy()->addDays(self::SAVED_OPEN_DAYS)
            : $this->created_at?->copy()->addHours(self::OPEN_HOURS);

        return $limit !== null && $limit->addHours($graceHours)->isPast();
    }

    /** 0-100, rounded. */
    public function percent(): int
    {
        return $this->total > 0 ? (int) round($this->correct / $this->total * 100) : 0;
    }

    /** Same rule as the game (scripts/pack_builder.gd, stars_for). */
    public static function starsFor(int $correct, int $total): int
    {
        if ($total <= 0) {
            return 0;
        }
        $ratio = $correct / $total;

        return $ratio >= 0.9 ? 3 : ($ratio >= 0.6 ? 2 : 1);
    }

    /**
     * Save the result the game sent; the play moves to the history.
     * Returns false when the play was already finished, also by a request
     * that got in first at the same moment (a resend, a double click).
     */
    public function finish(int $correct, int $total, array $results): bool
    {
        $correct = min($correct, $total);
        $this->fill([
            'status' => self::FINISHED,
            'correct' => $correct,
            'total' => $total,
            'stars' => self::starsFor($correct, $total),
            'results' => array_values($results),
            'finished_at' => now(),
            'progress' => null,
        ]);
        $this->updateTimestamps();

        // getDirty() gives the values as stored (results already JSON), and the
        // WHERE on status makes the check and the write one step in the database
        $updated = static::query()->whereKey($this->getKey())
            ->where('status', self::PLAYING)
            ->toBase()
            ->update($this->getDirty());

        if ($updated === 0) {
            $this->refresh();

            return false;
        }
        $this->syncOriginal();

        return true;
    }
}
