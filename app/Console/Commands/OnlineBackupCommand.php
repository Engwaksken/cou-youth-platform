<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Backups\OnlineBackups;
use Illuminate\Console\Command;
use Throwable;

/** Sends a backup to the online storage set in Admin > Settings > Backups. Scheduled nightly. */
final class OnlineBackupCommand extends Command
{
    protected $signature = 'cou:backup-online {--force : Back up now even when online backups are off or not due today}';

    protected $description = 'Upload a backup to the online storage configured in Settings.';

    public function handle(OnlineBackups $backups): int
    {
        if (! $this->option('force') && ! $backups->isDue()) {
            $this->line('Online backups are off, not set up, or not due today.');

            return self::SUCCESS;
        }

        try {
            $this->info('Uploaded '.$backups->run());

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
