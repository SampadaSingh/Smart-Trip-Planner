<?php

namespace App\Console\Commands;

class SyncOsmPlaces extends ImportOsmPlaces
{
    protected string $operation = 'sync';

    protected $description = 'Refresh a bounded OpenStreetMap scope while preserving administrator-curated values';

    public function __construct()
    {
        $this->signature = str_replace('osm:import', 'osm:sync', $this->signature);
        parent::__construct();
    }
}
