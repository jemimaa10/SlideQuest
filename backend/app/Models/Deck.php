<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An uploaded lecture deck and the game pack made from it. Belongs to the user
 * who uploaded it; each game played on it is a Play.
 *
 * @property int $id
 * @property int|null $user_id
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

    protected $fillable = [
        'title', 'original_name', 'file_path', 'status', 'error',
        'extractor', 'slides', 'pack', 'warnings',
    ];

    /** Every status, for the badges and the filter on the decks page. */
    public const STATUSES = [self::QUEUED, self::PROCESSING, self::REVIEW, self::READY, self::FAILED];

    protected function casts(): array
    {
        return [
            'slides' => 'array',
            'pack' => 'array',
            'warnings' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
