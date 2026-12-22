<?php

namespace App\Console\Commands;

use App\Services\TravelPackages\TravelPackageImporter;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Imports treks, expeditions, tours and cultural tours from Nepal Himalayan Hiker as unpublished travel
 * packages. Review and publish them in Admin › Trekking Packages › Imported packages.
 */
class ImportNepalHimalayanHiker extends Command
{
    protected $signature = 'catalog:import-nepal-himalayan-hiker
        {--dry-run : Read and parse, save report files, and write nothing to the database}
        {--category= : treks, expeditions, tours or cultural-tours}
        {--limit= : Read at most this many detail pages}
        {--only=* : Limit to package slugs, e.g. everest-base-camp-trek or tours/pokhara-day-tour}
        {--refresh : Rewrite unreviewed packages even when the page is unchanged}
        {--replace-source : Back up, then remove or supersede older trekking rows imported from this site}
        {--no-images : Do not store photo references (photos are never downloaded either way)}';

    protected $description = 'Import published trek, expedition and tour packages from Nepal Himalayan Hiker for review';

    public function handle(TravelPackageImporter $importer): int
    {
        $limit = $this->option('limit');
        if ($limit !== null && (! ctype_digit((string) $limit) || (int) $limit < 1)) {
            $this->error('--limit must be a positive whole number.');

            return self::INVALID;
        }
        try {
            $report = $importer->import([
                'category' => $this->option('category') ?: null, 'limit' => $limit === null ? null : (int) $limit, 'only' => (array) $this->option('only'),
                'dry_run' => (bool) $this->option('dry-run'), 'refresh' => (bool) $this->option('refresh'),
                'replace_source' => (bool) $this->option('replace-source'), 'images' => ! $this->option('no-images'),
            ], fn (string $line) => $this->line($line));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }

        if (isset($report['error'])) {
            $this->error($report['error']);
        }
        if ($report['discovery'] !== null) {
            $this->table(['Listing', 'Declared by the site', 'Discovered'], array_map(fn ($name, $row) => [$name, $row['declared'] ?? '—', $row['discovered']],
                array_keys($report['discovery']['categories']), $report['discovery']['categories']));
            $this->line('Unique packages: '.$report['discovery']['unique_packages'].' ('.collect($report['discovery']['types'])->map(fn ($count, $type) => "$count $type")->implode(', ')
                .'); repeated listings skipped: '.$report['discovery']['duplicate_listings_skipped'].'.');
            foreach ($report['discovery']['blocked_listings'] as $blocked) {
                $this->warn('Blocked listing: '.$blocked['url'].' — '.$blocked['reason']);
            }
        }
        $this->table(array_keys($report['counters']), [array_values($report['counters'])]);
        $this->line("Days: {$report['totals']['days']}; photo references: {$report['totals']['images']} ({$report['totals']['images_rejected']} rejected, 0 downloaded); unresolved stops: {$report['totals']['unresolved_stops']}.");
        foreach ($report['results'] as $row) {
            if (in_array($row['status'], ['failed', 'blocked', 'skipped'], true)) {
                $this->warn($row['status'].': '.$row['url'].' — '.$row['message']);
            }
        }
        if ($replacement = $report['replacement']) {
            $this->line(($report['dry_run'] ? 'Would replace' : 'Replaced')." earlier rows: {$replacement['deleted']} deleted ({$replacement['stages_deleted']} stages), {$replacement['superseded']} superseded, {$replacement['kept']} kept."
                .($replacement['backup'] ? ' Backup: storage/app/private/'.$replacement['backup'] : ''));
        }
        foreach ($report['files'] as $name => $file) {
            $this->line(ucfirst($name).' report: storage/app/private/'.$file);
        }
        $this->line($report['dry_run'] ? 'Dry run: no database rows were written.'
            : "Import run #{$report['run_id']} finished: {$report['status']}. Packages stay unpublished until reviewed.");

        return $report['status'] === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}
