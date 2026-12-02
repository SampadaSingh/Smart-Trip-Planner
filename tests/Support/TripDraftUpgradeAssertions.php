<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

trait TripDraftUpgradeAssertions
{
    private function assertDraftUpgrade(string $connection): void
    {
        $file = database_path('migrations/2026_12_02_113206_add_trip_draft_selections_and_windows.php');
        $baseline = array_values(array_filter(glob(database_path('migrations/*.php')), fn ($path) => $path !== $file));
        $this->assertSame(0, Artisan::call('migrate', ['--database' => $connection, '--path' => $baseline, '--realpath' => true, '--force' => true]), Artisan::output());
        $place = PlanningCatalogFixture::attraction('legacy-draft-fixture');
        $user = User::factory()->create();
        $trip = $user->trips()->create(['title' => 'Preserved legacy draft', 'start_date' => '2026-12-10', 'end_date' => '2026-12-12']);
        DB::table('trip_attraction_preferences')->insert(['trip_id' => $trip->id, 'attraction_id' => $place->id, 'preference_type' => 'preferred', 'notes' => 'Keep this note']);
        $before = (array) DB::table('trips')->find($trip->id);
        $this->assertSame(0, Artisan::call('migrate', ['--database' => $connection, '--force' => true]), Artisan::output());
        $this->assertSame($before, (array) DB::table('trips')->find($trip->id));
        $this->assertDatabaseHas('trip_attraction_preferences', ['trip_id' => $trip->id, 'attraction_id' => $place->id, 'notes' => 'Keep this note', 'is_selected' => false, 'stop_order' => null]);
        DB::table('trip_destinations')->insert(['trip_id' => $trip->id, 'destination_id' => $place->destination_id, 'sequence' => 1]);
        $migration = require $file;
        try {
            $migration->down();
            $this->fail('Lossy rollback was accepted.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('without losing data', $error->getMessage());
        }
        $this->assertTrue(Schema::hasTable('trip_destinations'));
        DB::table('trip_destinations')->where('trip_id', $trip->id)->delete();
        $migration->down();
        $this->assertFalse(Schema::hasTable('trip_destinations'));
        $this->assertDatabaseHas('trip_attraction_preferences', ['trip_id' => $trip->id, 'notes' => 'Keep this note']);
        $migration->up();
    }
}
