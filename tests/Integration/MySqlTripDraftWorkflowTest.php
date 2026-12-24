<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\Support\PlanningCatalogFixture;
use Tests\Support\TripDraftUpgradeAssertions;
use Tests\TestCase;

class MySqlTripDraftWorkflowTest extends TestCase
{
    use TripDraftUpgradeAssertions;

    public function test_native_mysql_upgrade_and_owned_revisioned_stop_persistence(): void
    {
        $this->assertTrue(app()->environment('testing'));
        // The trip dates below are fixed, so the clock is too.
        $this->travelTo('2026-12-02');
        $config = config('database.connections.mysql');
        $this->assertEmpty($config['url']);
        $this->assertContains($config['host'], ['localhost', '127.0.0.1', '::1']);
        $schema = 'smart_trip_planner_planning_test_'.bin2hex(random_bytes(6));
        $this->assertMatchesRegularExpression('/^smart_trip_planner_planning_test_[a-f0-9]{12}$/D', $schema);
        $this->assertNotSame($config['database'], $schema);
        $server = new PDO("mysql:host={$config['host']};port={$config['port']};charset=utf8mb4", $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $server->exec("CREATE DATABASE `{$schema}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $config['database'] = $schema;
        config(['database.connections.draft_mysql' => $config, 'database.default' => 'draft_mysql']);
        DB::purge('draft_mysql');
        $this->assertSame($schema, DB::scalar('SELECT DATABASE()'));
        $this->assertDraftUpgrade('draft_mysql');
        $data = PlanningCatalogFixture::dataset();
        $owner = User::factory()->create();
        $payload = ['title' => 'MySQL draft', 'trip_type' => 'city', 'start_date' => '2026-12-10', 'end_date' => '2026-12-11', 'timezone' => 'Asia/Kathmandu', 'traveler_count' => 2, 'budget_amount' => '42.25', 'budget_flexibility' => 'strict', 'route_type' => 'return_to_start', 'daily_start_time' => '08:00', 'daily_end_time' => '18:00', 'start_latitude' => '27.7', 'start_longitude' => '85.3'];
        $this->actingAs($owner)->post(route('traveler.trips.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $trip = $owner->trips()->latest('id')->firstOrFail();
        $rows = $data['places']->take(2)->map(fn ($place) => ['attraction_id' => $place->id, 'preference_type' => 'preferred', 'is_selected' => true])->all();
        $this->putJson(route('traveler.trips.stops', $trip), ['input_revision' => 1, 'stops' => $rows])->assertOk()->assertJsonPath('input_revision', 2);
        $this->putJson(route('traveler.trips.stops', $trip), ['input_revision' => 2, 'stops' => array_reverse($rows)])->assertOk()->assertJsonPath('input_revision', 3);
        $this->putJson(route('traveler.trips.stops', $trip), ['input_revision' => 1, 'stops' => []])->assertConflict();
        $this->getJson(route('traveler.trips.show', $trip))->assertOk()->assertJsonPath('stops.0.attraction_id', $rows[1]['attraction_id']);
        $this->putJson(route('traveler.trips.update', $trip), $payload + ['input_revision' => 3])->assertRedirect();
        $this->assertSame(3, $trip->fresh()->input_revision);
        $this->assertSame('42.25', $trip->fresh()->budget_amount);
        $this->actingAs(User::factory()->create())->getJson(route('traveler.trips.show', $trip))->assertForbidden();
        fwrite(STDOUT,"\nIsolated trip draft MySQL schema retained: {$schema}\n");
    }
}
