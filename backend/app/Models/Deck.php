<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An uploaded lecture deck and the game pack made from it. Belongs to the user
 * who uploaded it; each game played on it is a Play.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $share_code  set while the owner shares the deck
 * @property string $title
 * @property string $original_name
 * @property string $file_path
 * @property string $status
 * @property string|null $error
 * @property string|null $extractor
 * @property array|null $slides
 * @property array|null $pack
 * @property array|null $warnings
 */
class Deck extends Model
{
    public const QUEUED = 'queued';
    public const PROCESSING = 'processing';
    /** Items generated, not checked yet. Already playable. */
    public const REVIEW = 'review';
    /** Checked and saved by its owner. */
    public const READY = 'ready';
    public const FAILED = 'failed';

    /** A job is killed after 10 minutes (ProcessDeck::$timeout); past this a working deck is stuck. */
    public const STUCK_MINUTES = 12;

    protected $fillable = [
        'title', 'original_name', 'file_path', 'status', 'error', 'retry_at', 'share_code',
        'extractor', 'slides', 'pack', 'warnings',
    ];

    /** Every status, for the badges and the filter on the decks page. */
    public const STATUSES = [self::QUEUED, self::PROCESSING, self::REVIEW, self::READY, self::FAILED];

    protected function casts(): array
    {
        return [
            'slides' => 'array',
            'retry_at' => 'datetime',
            'pack' => 'array',
            'warnings' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Many-to-many: users who joined this deck with its share code (not the owner). */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $this->user_id === $user->id;
    }

    /** The owner, or someone who joined it while it was shared. */
    /** Many-to-many: the classes this deck was given to. */
    public function classrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class)->withTimestamps();
    }

    public function canBePlayedBy(?User $user): bool
    {
        return $this->isOwnedBy($user)
            || ($user !== null && $this->share_code !== null && $this->members()->whereKey($user->id)->exists())
            || ($user !== null && $this->classrooms()->whereHas('students', fn ($q) => $q->whereKey($user->id))->exists());
    }

    /**
     * Best finished game per player (practice games left out), best first.
     *
     * @return \Illuminate\Support\Collection<int, Play>
     */
    public function leaderboard(int $limit = 10)
    {
        return $this->plays()->finished()->where('practice', false)->where('total', '>', 0)
            ->with('user:id,name,username,avatar')
            ->get()
            ->sortByDesc(fn (Play $p) => [$p->correct / $p->total, -$p->finished_at->timestamp])
            ->unique('user_id')
            ->take($limit)
            ->values();
    }

    /** One-to-many: every game played on this deck. */
    public function plays(): HasMany
    {
        return $this->hasMany(Play::class);
    }

    /** The most recent finished game on this deck (one-to-one, of many). */
    public function lastPlay(): HasOne
    {
        return $this->hasOne(Play::class)->ofMany(['finished_at' => 'max'], fn ($q) => $q->where('status', Play::FINISHED));
    }

    public function isWorking(): bool
    {
        return in_array($this->status, [self::QUEUED, self::PROCESSING], true);
    }

    /**
     * Still "working" long after any job could have finished: the worker was
     * stopped or restarted mid-job. Such a deck can be tried again or deleted.
     */
    public function isStuck(): bool
    {
        if (! $this->isWorking() || $this->updated_at === null) {
            return false;
        }
        // waiting for the AI to be free again: alive until a while after that try was due
        $lastSign = $this->retry_at !== null && $this->retry_at->gt($this->updated_at)
            ? $this->retry_at
            : $this->updated_at;

        return $lastSign->lt(now()->subMinutes(self::STUCK_MINUTES));
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::REVIEW, self::READY], true);
    }

    /** Ready for the game: generated, and with at least one item. */
    public function isPlayable(): bool
    {
        return $this->isEditable() && $this->items() !== [];
    }

    /** @return array<int, array<string, mixed>> */
    public function items(): array
    {
        return $this->pack['items'] ?? [];
    }

    /** @return array<int, array<string, mixed>> */
    public function itemsOfType(string $type): array
    {
        return array_values(array_filter($this->items(), fn ($item) => ($item['type'] ?? null) === $type));
    }
}
