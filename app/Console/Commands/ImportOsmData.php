<?php

namespace App\Console\Commands;

use App\Services\Geographic\NepalCatalogImportService;
use Illuminate\Console\Command;

class ImportOsmData extends Command
{
    protected $signature = 'app:import-osm-data
        {file? : Optional local snapshot file (defaults to Geofabrik NP PBF pipeline)}
        {--provider=osm : Data provider}
        {--dry-run : Preview without saving records}
        {--mark-stale : Mark absent snapshot items stale}';

    protected $description = 'Import Nepal geographic catalog data via structured snapshot or Geofabrik PBF pipeline';

    public function handle(NepalCatalogImportService $pipeline): int
    {
        $file = $this->argument('file');
        if ($file === null) {
            return $this->call('osm:import-pbf', [
                'region' => 'NP',
                '--dry-run' => (bool) $this->option('dry-run'),
            ]);
        }

        $result = $pipeline->importSnapshot(
            $file,
            (string) $this->option('provider'),
            (bool) $this->option('dry-run'),
            (bool) $this->option('mark-stale')
        );
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return in_array($result['status'], ['succeeded', 'dry-run'], true) ? self::SUCCESS : self::FAILURE;
    }
}
