<?php

use App\Models\Trip;
use App\Models\User;
use App\Services\Planning\ItineraryGenerationRuns;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\PlanningCatalogFixture;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[$script, $schema, $action, $actorId, $tripId, $target, $head] = $argv;
if (! preg_match('/^smart_trip_planner_planning_test_[a-f0-9]{12}$/D', $schema)) {
    throw new RuntimeException('Expected a generated MySQL fixture name.');
}
$mysql = config('database.connections.mysql');
config(['database.connections.mysql' => array_replace($mysql, ['database' => $schema]), 'database.default' => 'mysql']);
PlanningCatalogFixture::guard();
$trip = Trip::findOrFail($tripId);
$actor = User::findOrFail($actorId);
$runs = app(ItineraryGenerationRuns::class);
echo 'READY '.DB::scalar('SELECT CONNECTION_ID()').PHP_EOL;
flush();
try {
    $result = match ($action) {
        'request' => $runs->request($actor, $trip, $trip->input_revision, $target, $head === '' ? null : (int) $head)->id,
        'claim' => $runs->claim((int) $tripId, (int) $target)?->attempt_token,
        'activate' => $runs->activate($actor, $trip, (int) $target, $trip->input_revision, $head === '' ? null : (int) $head),
    };
    echo json_encode(['status' => 200, 'result' => $result], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (HttpExceptionInterface $exception) {
    echo json_encode(['status' => $exception->getStatusCode()], JSON_THROW_ON_ERROR).PHP_EOL;
}
