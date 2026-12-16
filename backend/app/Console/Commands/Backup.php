<?php

namespace App\Console\Commands;

use App\Support\Backups;
use Illuminate\Console\Command;
use Throwable;

/** Copy the database: php artisan slidequest:backup (also runs every day by itself). */
class Backup extends Command
{
    protected $signature = 'slidequest:backup';

    protected $description = 'Copy the database to storage/app/backups (the newest '.Backups::KEEP.' are kept)';

    public function handle(): int
    {
        try {
            $name = Backups::make();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Saved {$name}.");

        return self::SUCCESS;
    }
}
