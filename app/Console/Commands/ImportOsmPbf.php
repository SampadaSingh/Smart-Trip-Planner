<?php

namespace App\Console\Commands;

use App\Models\OsmImportRun;
use App\Services\Geographic\GeographicException;
use App\Services\Geographic\PbfImportService;
use App\Services\Geographic\PbfSource;
use Illuminate\Console\Command;
use Throwable;

class ImportOsmPbf extends Command
{
    protected $signature = 'osm:import-pbf {region=NP : Configured country extract code}
        {--file= : Read an existing local .osm.pbf instead of downloading}
        {--refresh : Download a fresh regional snapshot}
        {--dry-run : Extract and validate without writing catalog or import history}
        {--mark-stale : Mark provider records absent from this complete regional snapshot as stale}
        {--resume= : Continue an unfinished run against its exact cached source}
        {--check : Check local prerequisites only; no network or catalog writes}';

    protected $description = 'Download and stream a regional PBF into the geographic catalog';

    public function handle(PbfSource $source, PbfImportService $imports): int
    {
        $lock = null;
        try {
            $region = strtoupper($this->argument('region'));
            if (! config('osm-pbf.regions.'.$region)) {
                throw new GeographicException('Unsupported region; configured region: NP.', 422);
            }
            $source->checkDependencies();
            if ($this->option('check')) {
                $this->info('Python/pyosmium and curl are available. No data downloaded or imported.');

                return self::SUCCESS;
            }
            if ($this->option('refresh') && ($this->option('resume') || $this->option('file'))) {
                throw new GeographicException('--refresh cannot be combined with --resume or --file.', 422);
            }
            if ($this->option('resume') && (! ctype_digit((string) $this->option('resume')) || (int) $this->option('resume') < 1)) {
                throw new GeographicException('--resume must be a positive import run ID.', 422);
            }
            // A process-owned file lock covers extraction and persistence without an expiring TTL.
            $lock = fopen(storage_path('app/private/osm-pbf.lock'), 'c');
            if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
                throw new GeographicException('Another PBF command is already running.', 409);
            }
            $this->line('Preparing '.$region.' PBF. Download/extraction may take several minutes.');
            if ($this->option('resume')) {
                $run = OsmImportRun::findOrFail($this->option('resume'));
                $manifest = $run->scope['manifest'] ?? [];
                if (($run->scope['source'] ?? null) !== 'pbf' || ($manifest['region'] ?? null) !== $region) {
                    throw new GeographicException('The selected run is not a PBF import for this region.', 422);
                }
            } else {
                $manifest = $source->prepare($region, $this->option('file'), (bool) $this->option('refresh'), config('geographic.categories'));
            }
            $result = $imports->import($manifest, (bool) $this->option('dry-run'), $this->option('resume') ? (int) $this->option('resume') : null, (bool) $this->option('mark-stale'));
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            if ($result['status'] === 'partial') {
                $this->warn('Completed with skipped records. Inspect counters and extract_counts; no missing records were invented.');
            }

            return $result['status'] === 'partial' ? self::FAILURE : self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
            $this->line('For an interrupted import, find its run ID in admin geographic history and use --resume=ID.');

            return self::FAILURE;
        } finally {
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }
}
