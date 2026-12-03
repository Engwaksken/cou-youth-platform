<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Organisation\ChurchImport;
use Illuminate\Console\Command;

/** Bulk-load archdeaconries, parishes, churches and locations from a CSV file. */
final class ImportChurches extends Command
{
    protected $signature = 'churches:import
        {file : CSV with the columns '.'diocese, archdeaconry, parish, church, address, latitude, longitude, service_times, youth_fellowship_times, phone, email}
        {--dry-run : Check the file and report what would change, without saving}
        {--template : Print the empty template instead of importing}';

    protected $description = 'Import churches and their locations per diocese from a CSV file';

    public function handle(ChurchImport $import): int
    {
        if ($this->option('template')) {
            $this->output->write(ChurchImport::template());

            return self::SUCCESS;
        }

        $path = (string) $this->argument('file');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error("Cannot read {$path}.");

            return self::FAILURE;
        }

        $read = $import->read($path);
        foreach ($read['errors'] as $error) {
            $this->error($error);
        }
        if ($read['errors'] !== []) {
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $report = $import->import($read['rows'], null, $dryRun);

        $this->table(['', 'Count'], [
            ['Rows read', count($read['rows'])],
            ['New archdeaconries', $report['created']['archdeaconry']],
            ['New parishes', $report['created']['parish']],
            ['New churches', $report['created']['local_church']],
            ['Churches with updated contact details', $report['updated']],
            ['Church Locator entries added or changed', $report['locations']],
        ]);

        if ($report['errors'] !== []) {
            foreach ($report['errors'] as $error) {
                $this->error($error);
            }
            $this->error('Nothing was saved. Fix the rows above and run the import again.');

            return self::FAILURE;
        }

        $this->info($dryRun ? 'Dry run: the file is valid. Nothing was saved.' : 'Import saved.');

        return self::SUCCESS;
    }
}
