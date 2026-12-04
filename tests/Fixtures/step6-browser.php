<?php

// Isolated browser fixture. Run setup once, then use as the PHP development-server router.
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\ItineraryFixture;
use Tests\Support\PlanningCatalogFixture;

$root = dirname(__DIR__, 2);
$directory = sys_get_temp_dir().'/trip-planning-browser-step6';
$database = $directory.'/planning-fixture.sqlite';
$setup = PHP_SAPI === 'cli' && ($argv[1] ?? '') === 'setup';
if (! $setup && PHP_SAPI !== 'cli-server') {
    exit('Browser fixture requires the local PHP server.');
}
if (! $setup && preg_match('#^/(build/|favicon.ico)#', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}
putenv('APP_ENV=testing');
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$request = Request::capture();
$app->instance('request', $request);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
config(['app.env' => 'testing', 'app.url' => 'http://127.0.0.1:8811', 'database.default' => 'sqlite',
    'database.connections.sqlite.database' => $database, 'cache.default' => 'array', 'session.driver' => 'file',
    'session.files' => $directory.'/sessions',
    'geographic.providers.osrm.url' => 'https://fixture.invalid', 'geographic.providers.osrm.interval' => 0,
    'geographic.providers.nominatim.url' => 'https://fixture.invalid', 'geographic.providers.nominatim.interval' => 0,
    'geographic.tiles.provider' => 'raster']);
if ($setup) {
    if (is_file($database)) {
        exit('Fixture already exists; reuse it or choose a fresh temporary fixture directory.');
    }
    if (! is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    touch($database);
    PlanningCatalogFixture::guard();
    Artisan::call('migrate', ['--force' => true]);
    ItineraryFixture::catalog();
    ItineraryFixture::traveler();
    echo "Isolated browser fixture prepared: {$database}\n";
    exit;
}
PlanningCatalogFixture::guard();
if (! is_dir($directory.'/sessions')) {
    mkdir($directory.'/sessions', 0700, true);
}
Http::preventStrayRequests();
Http::fake([
    'https://fixture.invalid/table/*' => function ($request) {
        $points = explode(';', urldecode(basename(parse_url($request->url(), PHP_URL_PATH))));

        return Http::response(ItineraryFixture::matrix(count($points)));
    },
    'https://fixture.invalid/search*' => Http::response([['display_name' => 'Kathmandu fixture start (synthetic)', 'lat' => '27.69', 'lon' => '85.29', 'osm_type' => 'node', 'osm_id' => 1]]),
    'https://fixture.invalid/route/*' => function ($request) {
        $pairs = explode(';', urldecode(basename(parse_url($request->url(), PHP_URL_PATH))));
        $coordinates = array_map(fn ($pair) => array_map('floatval', explode(',', $pair)), $pairs);

        return Http::response(['code' => 'Ok', 'routes' => [['distance' => 1000, 'duration' => 300, 'geometry' => ['type' => 'LineString', 'coordinates' => $coordinates], 'legs' => [['distance' => 1000, 'duration' => 300]]]], 'waypoints' => array_map(fn ($point) => ['location' => $point], $coordinates)]);
    },
]);
Auth::onceUsingId(User::firstOrFail()->id);
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($job = Queue::connection('itineraries')->pop()) {
        $job->fire();
    }
}
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
