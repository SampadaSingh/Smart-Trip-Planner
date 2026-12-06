<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('catalog:recompute-scores')->dailyAt('02:15')->withoutOverlapping();
Schedule::command('catalog:detect-duplicates')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('catalog:audit --save')->dailyAt('02:45')->withoutOverlapping();

if (filter_var(env('OSM_SCHEDULED_PBF_IMPORT', false), FILTER_VALIDATE_BOOLEAN)) {
    Schedule::command('osm:import-pbf NP --refresh')->weeklyOn(0, '03:00')->withoutOverlapping();
}
