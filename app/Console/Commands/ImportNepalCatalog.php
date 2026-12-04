<?php

namespace App\Console\Commands;

use App\Models\OsmImportRun;
use App\Services\Geographic\NepalCatalogImportService;
use App\Services\Geographic\WikidataCatalogProvider;
use Illuminate\Console\Command;
use Throwable;

class ImportNepalCatalog extends Command
{
    protected $signature = 'catalog:import-nepal
        {file? : Local JSON, GeoJSON FeatureCollection, or GeoJSONSeq/NDJSON snapshot file}
        {--provider=osm : Provider name (osm, ntb, official_authority, wikidata, geonames)}
        {--dry-run : Validate, match, and preview without database writes}
        {--refresh : Fetch a fresh Wikidata snapshot instead of using the daily cache}
        {--mark-stale : Mark provider attractions missing from this snapshot as stale instead of deleting}
        {--error-report= : Write structured CSV error/diagnostics report to path}';

    protected $description = 'Run the idempotent Nepal destination and attraction catalog ingestion pipeline';

    public function handle(NepalCatalogImportService $pipeline, WikidataCatalogProvider $wikidata): int
    {
        try {
            $provider = $this->option('provider');
            $file = $this->argument('file');
            if ($provider === 'wikidata' && $file === null) {
                $file = $wikidata->snapshot((bool) $this->option('refresh'));
                $this->info("Wikidata snapshot: {$file}");
            }
            if ($file === null) {
                $this->error('A snapshot file is required for this provider.');

                return self::FAILURE;
            }
            $result = $pipeline->importSnapshot(
                $file,
                $provider,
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
