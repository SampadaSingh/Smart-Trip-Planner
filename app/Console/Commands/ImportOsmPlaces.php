<?php

namespace App\Console\Commands;

use App\Models\OsmImportRun;
use App\Services\Geographic\GeographicException;
use App\Services\Geographic\OpenStreetMapImportService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Throwable;

class ImportOsmPlaces extends Command
{
    protected $signature = 'osm:import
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
        {--queue : Queue the bounded import (the default)}
        {--inline : Execute a small import in the current process}
        {--retry= : Retry a failed/partial import as a new history entry}';

    protected $description = 'Import a bounded set of real OpenStreetMap places; queue by default';

    protected string $operation = 'import';

    public function handle(OpenStreetMapImportService $imports): int
    {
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
                $this->table(['Total', 'Create', 'Update', 'Protected', 'Skipped', 'Failed'], [array_values($preview['counters'])]);

                return ($preview['counters']['skipped'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
            }
            $run = $imports->start($scope, null, ! $this->option('inline'));
            $this->info('Import run '.$run->id.': '.$run->status);
            if ($run->status === 'queued' || $run->status === 'retrying') {
                $this->line('Run php artisan queue:work --timeout=75 --tries=3 to process queued geographic imports.');
            } else {
                $this->table(['Total', 'Created', 'Updated', 'Protected', 'Skipped', 'Failed'], [array_values($run->counters)]);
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
}
