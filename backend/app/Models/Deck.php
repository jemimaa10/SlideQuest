<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An uploaded lecture deck and the game pack made from it.
 *
 * @property int $id
 * @property string $title
 * @property string $original_name
 * @property string $file_path
 * @property string $status
 * @property string|null $error
 * @property string|null $extractor
 * @property array|null $slides
 * @property array|null $pack
 * @property array|null $warnings
 * @property \Illuminate\Support\Carbon|null $published_at
 */
class Deck extends Model
{
    public const QUEUED = 'queued';
    public const PROCESSING = 'processing';
    public const REVIEW = 'review';
    public const PUBLISHED = 'published';
    public const FAILED = 'failed';

    protected $fillable = [
        'title', 'original_name', 'file_path', 'status', 'error',
        'extractor', 'slides', 'pack', 'warnings', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'slides' => 'array',
            'pack' => 'array',
            'warnings' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function isWorking(): bool
    {
        return in_array($this->status, [self::QUEUED, self::PROCESSING], true);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::REVIEW, self::PUBLISHED], true);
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
