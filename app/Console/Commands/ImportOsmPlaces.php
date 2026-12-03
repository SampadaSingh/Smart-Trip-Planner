<?php

namespace App\Console\Commands;

use App\Models\OsmImportRun;
use App\Services\Geographic\GeographicException;
use App\Services\Geographic\OpenStreetMapImportService;
use App\Services\Geographic\OsmImportService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Throwable;

class ImportOsmPlaces extends Command
{
    protected $signature = 'osm:import
        {file? : Local GeoJSONSeq path, or NP for the legacy PBF shortcut}
        {--batch=500 : GeoJSONSeq batch size, 1..2000}
        {--city= : Resolve a city or select an existing destination by name}
        {--country=NP : Two-letter country code for city resolution}
        {--destination= : Explicit active destination ID}
        {--lat= : Center latitude}
        {--lng= : Center longitude}
        {--radius=5000 : Radius in meters (maximum 25000)}
        {--bbox= : South,west,north,east geographic bounds}
        {--area= : OSM administrative area ID, intersected with bounds or destination radius}
        {--category=* : Category slug; repeat to select several}
        {--dry-run : Fetch and preview without domain writes or queued jobs}
        {--mark-stale : Mark missing records stale after complete snapshot sync}
        {--queue : Queue the bounded import (the default)}
        {--inline : Execute a small import in the current process}
        {--retry= : Retry a failed/partial import as a new history entry}';

    protected $description = 'Import a bounded set of real OpenStreetMap places; queue by default';

    protected string $operation = 'import';

    public function handle(OpenStreetMapImportService $imports, OsmImportService $geoJson): int
    {
        if ($this->argument('file') !== null) {
            foreach ($this->options() as $name => $value) {
                if (in_array($name, ['city', 'destination', 'lat', 'lng', 'bbox', 'area', 'category', 'queue', 'inline', 'retry'], true) && $value) {
                    $this->error('Use osm:import-pbf for PBF options; omit the region for Overpass options.');

                    return self::FAILURE;
                }
            }

            if (strtoupper($this->argument('file')) === 'NP' && ! is_file($this->argument('file'))) {
                return $this->call('osm:import-pbf', [
                    'region' => 'NP',
                    '--dry-run' => $this->option('dry-run'),
                    '--mark-stale' => (bool) $this->option('mark-stale'),
                ]);
            }
            try {
                $batch = filter_var($this->option('batch'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2000]]);
                if ($batch === false) {
                    throw new \InvalidArgumentException('--batch must be an integer from 1 to 2000.');
                }
                $result = $geoJson->import($this->argument('file'), $this->option('country'), $batch, (bool) $this->option('dry-run'), function ($stats, $size): void {
                    $this->line(sprintf('%.1f%% | records %d | eligible %d | created %d | updated %d | irrelevant %d | invalid %d', $size > 0 ? $stats['bytes'] / $size * 100 : 100, $stats['records'], $stats['eligible'], $stats['created'], $stats['updated'], $stats['skipped'], $stats['invalid']));
                }, (bool) $this->option('mark-stale'));
                $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

                return $result['statistics']['invalid'] > 0 ? self::FAILURE : self::SUCCESS;
            } catch (Throwable $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
        }
        try {
            if ($this->option('queue') && $this->option('inline')) {
                $this->error('Choose either --queue or --inline.');

                return self::FAILURE;
            }
            if ($this->option('retry')) {
                $run = OsmImportRun::findOrFail($this->option('retry'));
                if (! in_array($run->status, ['failed', 'partial'], true)) {
                    $this->error('Only failed or partial imports can be retried.');

                    return self::FAILURE;
                }
                $scope = $run->scope;
            } else {
                $raw = array_filter([
                    'city' => $this->option('city'), 'country' => $this->option('country'),
                    'destination_id' => $this->option('destination'), 'lat' => $this->option('lat'), 'lng' => $this->option('lng'),
                    'radius' => $this->option('radius'), 'bbox' => $this->option('bbox'), 'area_id' => $this->option('area'),
                    'categories' => $this->option('category'), 'operation' => $this->operation,
                    'mark_stale' => (bool) $this->option('mark-stale'),
                ], fn ($value) => $value !== null && $value !== '');
                $this->line('City resolution may make one identified, cached Nominatim request. Geographic data is fetched only for this bounded scope.');
                $scope = $imports->prepare($raw);
            }
            $this->line('Scope: '.($scope['label'] ?? $scope['scope_type']));
            $this->line('Query bounds: '.json_encode($scope['query'], JSON_THROW_ON_ERROR));
            $this->line('Categories: '.implode(', ', $scope['categories'] ?: ['all supported']));
            if ($this->option('dry-run')) {
                $this->line('Dry-run: a bounded cached Overpass request may be made; no destination, category, attraction, run or job is written.');
                $preview = $imports->preview($scope);
                $this->table(['Total', 'Create', 'Update', 'Protected', 'Skipped', 'Failed'], [$this->counterRow($preview['counters'])]);

                return ($preview['counters']['skipped'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
            }
            $run = $imports->start($scope, null, ! $this->option('inline'));
            $this->info('Import run '.$run->id.': '.$run->status);
            if ($run->status === 'queued' || $run->status === 'retrying') {
                $this->line('Run php artisan queue:work --timeout=75 --tries=3 to process queued geographic imports.');
            } else {
                $this->table(['Total', 'Created', 'Updated', 'Protected', 'Skipped', 'Failed'], [$this->counterRow($run->counters)]);
            }

            return in_array($run->status, ['queued', 'running', 'retrying', 'succeeded'], true) ? self::SUCCESS : self::FAILURE;
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->error($message);
                }
            }
        } catch (GeographicException $exception) {
            $this->error($exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            $this->error('The import could not finish. Check the import history and application log.');
        }

        return self::FAILURE;
    }

    private function counterRow(?array $counters): array
    {
        return [
            $counters['total'] ?? 0,
            $counters['created'] ?? 0,
            $counters['updated'] ?? 0,
            $counters['protected'] ?? 0,
            $counters['skipped'] ?? 0,
            $counters['failed'] ?? 0,
        ];
    }
}
