<?php

namespace App\Console\Commands;

use App\Models\OsmImportRun;
use App\Services\Geographic\NepalCatalogImportService;
use Illuminate\Console\Command;
use Throwable;

class ImportNepalCatalog extends Command
{
    protected $signature = 'catalog:import-nepal
        {file : Local JSON, GeoJSON FeatureCollection, or GeoJSONSeq/NDJSON snapshot file}
        {--provider=osm : Provider name (osm, ntb, official_authority, wikidata, geonames)}
        {--dry-run : Validate, match, and preview without database writes}
        {--mark-stale : Mark provider attractions missing from this snapshot as stale instead of deleting}
        {--error-report= : Write structured CSV error/diagnostics report to path}';

    protected $description = 'Run the idempotent Nepal destination and attraction catalog ingestion pipeline';

    public function handle(NepalCatalogImportService $pipeline): int
    {
        try {
            $result = $pipeline->importSnapshot(
                $this->argument('file'),
                $this->option('provider'),
                (bool) $this->option('dry-run'),
                (bool) $this->option('mark-stale')
            );

            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            if ($path = $this->option('error-report')) {
                if (! empty($result['run_id'])) {
                    $run = OsmImportRun::findOrFail($result['run_id']);
                    file_put_contents($path, $pipeline->exportErrorReportCsv($run));
                    $this->info("Error report saved to {$path}");
                } else {
                    file_put_contents($path, json_encode($result['error_report'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                    $this->info("Dry-run diagnostics saved to {$path}");
                }
            }

            return in_array($result['status'], ['succeeded', 'dry-run'], true) ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
