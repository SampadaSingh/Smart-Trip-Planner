<?php

namespace App\Console\Commands;

use App\Services\Treks\TrekReferenceImporter;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Imports the selected trekking packages listed in config/trek_references.php as reference data.
 * Imported packages are unpublished and unverified until an administrator reviews them in
 * Admin › Trekking Packages.
 */
class ImportTrekReferences extends Command
{
    protected $signature = 'catalog:import-trek-references
        {--only=* : Limit to package keys from config/trek_references.php}
        {--dry-run : Fetch and parse, report what would change, and write nothing}';

    protected $description = 'Import selected trekking package references (day-wise route, price, lodging, meals) from the configured site';

    public function handle(TrekReferenceImporter $importer): int
    {
        try {
            $result = $importer->import((array) $this->option('only'), (bool) $this->option('dry-run'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }

        $this->table(['Package', 'Status', 'Days', 'Published price', 'Unplaced stops', 'Note'], array_map(fn ($row) => [
            $row['name'] ?? $row['package'], $row['status'], $row['days'] ?? '—', $row['price'] ?? '—',
            $row['unplaced_stages'] ?? '—', $row['message'],
        ], $result['results']));
        foreach ($result['results'] as $row) {
            foreach ($row['warnings'] ?? [] as $warning) {
                $this->warn(($row['name'] ?? $row['package']).': '.$warning);
            }
        }
        $this->line($this->option('dry-run')
            ? 'Dry run: nothing was written.'
            : 'Import run #'.$result['run_id'].' finished: '.$result['status'].'. Review imported packages in Admin › Trekking Packages before publishing.');

        return $result['status'] === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}
