<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Copies of the SQLite database (every account, deck and game), kept next to the
 * uploads in storage/app/backups: on Railway that is the volume.
 * The newest few are kept; older ones are removed.
 */
class Backups
{
    public const KEEP = 7;

    public static function dir(): string
    {
        return storage_path('app/backups');
    }

    /** Make a copy now; its file name. */
    public static function make(): string
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Backups are made for SQLite only; use your database\'s own backup tool.');
        }
        File::ensureDirectoryExists(self::dir());
        $name = 'slidequest-'.now()->format('Y-m-d-His').'.sqlite';
        $path = self::dir().DIRECTORY_SEPARATOR.$name;
        // a consistent copy, even while the site is being used
        DB::statement('VACUUM INTO ?', [$path]);
        self::prune();

        return $name;
    }

    /**
     * Newest first.
     *
     * @return list<array{name: string, size: int, time: int}>
     */
    public static function all(): array
    {
        $files = glob(self::dir().DIRECTORY_SEPARATOR.'slidequest-*.sqlite') ?: [];
        $list = array_map(fn (string $f) => ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)], $files);
        usort($list, fn ($a, $b) => strcmp($b['name'], $a['name']));

        return $list;
    }

    /** Full path of a backup by its name; null for anything that is not one. */
    public static function path(string $name): ?string
    {
        if (! preg_match('/^slidequest-\d{4}-\d{2}-\d{2}-\d{6}\.sqlite$/', $name)) {
            return null;
        }
        $path = self::dir().DIRECTORY_SEPARATOR.$name;

        return is_file($path) ? $path : null;
    }

    private static function prune(): void
    {
        foreach (array_slice(self::all(), self::KEEP) as $old) {
            File::delete(self::dir().DIRECTORY_SEPARATOR.$old['name']);
        }
    }
}
