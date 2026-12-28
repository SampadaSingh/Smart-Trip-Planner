<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\TransportMode;
use App\Services\Planning\OpeningHoursService;
use App\Services\Planning\PlanningReadinessService;
use Database\Seeders\DestinationSeeder;
use Database\Seeders\KathmanduPlanningSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KathmanduPlanningSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_creates_ready_catalog_data_and_preserves_later_edits(): void
    {
        $this->seed([DestinationSeeder::class, KathmanduPlanningSeeder::class]);

        $place = Attraction::sole();
        $mode = TransportMode::where('mode_code', 'kathmandu-day-taxi')->firstOrFail();
        $rate = $mode->rates()->sole();
        $this->assertTrue(app(PlanningReadinessService::class)->check($place)['ready']);
        $this->assertSame('400.00', $place->entrance_fee);
        $this->assertSame('Kathmandu', $place->destination->name);
        $this->assertSame(85650618, $place->osm_id);
        $hours = app(OpeningHoursService::class)->forDates($place, ['2026-12-05', '2026-12-06']);
        $this->assertSame('2026-12-05T09:00:00+05:45', $hours['2026-12-05']['windows'][0]['opens_at']);
        $this->assertSame('2026-12-06T21:00:00+05:45', $hours['2026-12-06']['windows'][0]['closes_at']);
        $this->assertTrue($mode->isSupported());
        $this->assertSame('58.00', $rate->base_fare);
        $this->assertSame('60.00', $rate->rate_per_km);
        $this->assertNull($rate->destination_id);

        $place->update(['entrance_fee' => '410.00']);
        $rate->update(['base_fare' => '59.00', 'is_active' => false]);
        $this->seed(KathmanduPlanningSeeder::class);
        $this->assertSame('410.00', $place->fresh()->entrance_fee);
        $this->assertSame('59.00', $rate->fresh()->base_fare);
        $this->assertFalse($rate->fresh()->is_active);
        $this->assertDatabaseCount('attractions', 1);
        $this->assertDatabaseCount('attraction_opening_hours', 7);
        $this->assertDatabaseCount('transport_rates', 11);
        $this->assertDatabaseCount('users', 0);
    }
}
