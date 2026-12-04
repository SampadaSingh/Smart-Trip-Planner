<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use App\Models\Destination;
use App\Services\Geographic\GeocodingService;
use App\Services\Geographic\RoutingService;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// Public geographic requests only. No trip, catalog, or itinerary writes; existing provider caches may fill.
try {
    $places = app(GeocodingService::class)->search('Kathmandu', 'np');
    echo json_encode(['geocoding' => collect($places)->take(2)->map(fn ($place) => array_intersect_key($place, array_flip(['name', 'latitude', 'longitude', 'provider'])))], JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch (Throwable $error) {
    echo 'Geocoding: '.$error->getMessage().PHP_EOL;
}
$destinations = Destination::whereIn('name', ['Kathmandu', 'Pokhara', 'Lo Manthang'])->get()->keyBy('name');
foreach ([['Kathmandu', 'Pokhara'], ['Pokhara', 'Lo Manthang']] as [$from, $to]) {
    try {
        $points = collect([$destinations->get($from), $destinations->get($to)])->map(fn ($place) => ['latitude' => (float) $place->latitude, 'longitude' => (float) $place->longitude])->all();
        $route = app(RoutingService::class)->route($points, 'driving');
        echo json_encode(['from' => $from, 'to' => $to, 'km' => $route['distance_meters'] / 1000, 'minutes' => $route['duration_seconds'] / 60, 'geometry_points' => count($route['geometry']['coordinates']), 'provider' => $route['provider'], 'profile' => $route['profile']]).PHP_EOL;
    } catch (Throwable $error) {
        echo $from.' → '.$to.': '.$error->getMessage().PHP_EOL;
    }
}
