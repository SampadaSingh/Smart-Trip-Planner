<?php

// Read-only audit; does not import, promote, seed, or update application records.
use App\Models\Attraction;
use App\Models\Trip;
use App\Services\Planning\PlanningReadinessService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::getDriverName() === 'mysql') {
    DB::statement('SET TRANSACTION READ ONLY');
}
DB::beginTransaction();
try {
    $source = DB::table('places')->selectRaw("COUNT(*) AS total, SUM(latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180) AS valid_coordinates, SUM(name_en IS NOT NULL AND name_en <> '') AS english_alias, SUM(place_category_id IS NOT NULL) AS categorized, SUM(description IS NOT NULL AND description <> '') AS descriptions, SUM(opening_hours IS NOT NULL AND opening_hours <> '') AS raw_opening_hours")->first();
    $tags = [];
    foreach (['image', 'wikimedia_commons', 'fee', 'charge', 'duration'] as $tag) {
        $tags[$tag] = DB::table('places')->whereNotNull('osm_tags->'.$tag)->count();
    }
    $reviewed = Attraction::with(['destination', 'category', 'tags', 'weeklyHours', 'dateExceptions'])->get()->map(fn ($place) => [
        'id' => $place->id, 'name' => $place->name, 'destination' => $place->destination?->name,
        'image' => filled($place->image_path), 'description' => filled($place->description),
        'readiness' => app(PlanningReadinessService::class)->check($place),
    ]);
    $destinations = DB::table('destinations')->whereIn('name', ['Kathmandu', 'Pokhara', 'Lo Manthang', 'Jomsom'])->get(['id', 'name', 'latitude', 'longitude']);
    $trips = Trip::with(['destinations', 'transportModes'])->whereDate('start_date', '2026-12-09')->whereDate('end_date', '2026-12-11')->get()->map(fn ($trip) => [
        'id' => $trip->id, 'title' => $trip->title, 'start' => $trip->start_location_text, 'resolved_start' => $trip->start_latitude !== null && $trip->start_longitude !== null,
        'destinations' => $trip->destinations->pluck('name'), 'travelers' => $trip->traveler_count,
        'budget' => $trip->budget_amount, 'modes' => $trip->transportModes->pluck('name'),
    ]);
    echo json_encode(compact('source', 'tags', 'reviewed', 'destinations', 'trips'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} finally {
    DB::rollBack();
}
