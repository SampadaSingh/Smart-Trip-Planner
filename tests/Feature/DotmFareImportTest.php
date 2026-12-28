<?php

namespace Tests\Feature;

use App\Models\TransportMode;
use App\Models\TransportRouteFare;
use App\Services\Geographic\DistanceMatrixService;
use App\Services\Planning\DotmFareImporter;
use App\Services\Planning\ItineraryRoadFares;
use App\Services\Planning\OfficialBusFareMatcher;
use Database\Seeders\RoadTransportModeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class DotmFareImportTest extends TestCase
{
    use RefreshDatabase;

    private function page(int $firstFare = 500): string
    {
        $objects = [];
        for ($id = 1; $id <= 200; $id++) {
            $normal = $id === 1 ? $firstFare : 500 + $id;
            $objects[] = sprintf('{id:%d,origin:"City %d",destination:"Town %d",route:"City %d-Town %d",distance:"100",oldfare:"490",normalfare:"%d",deluxefare:"600",superdeluxefare:"720",}', $id, $id, $id, $id, $id, $normal);
        }

        return '<html><script>var passengerData = ['.implode(',', $objects).'];</script></html>';
    }

    public function test_import_is_idempotent_keeps_history_and_never_confirms_an_undated_page_automatically(): void
    {
        $this->seed(RoadTransportModeSeeder::class);
        $importer = app(DotmFareImporter::class);
        $rows = $importer->parse($this->page());
        $this->assertCount(200, $rows);

        $this->assertSame(200, $importer->import($rows)['created']);
        $this->assertSame(200, $importer->import($rows)['unchanged']);
        $this->assertDatabaseCount('transport_route_fares', 211);
        $this->assertDatabaseHas('transport_route_fares', ['source_record_id' => '1', 'origin' => 'City 1',
            'normal_fare' => '500.00', 'previous_fare' => '490.00', 'validity_status' => 'pending', 'effective_from' => null]);

        $notice = 'https://www.dotm.gov.np/content/127/updatedfarerates/';
        $importer->import($rows, '2026-12-01', '2026-11-25', $notice, ['1']);
        $confirmed = TransportRouteFare::where('source_record_id', '1')->sole();
        $this->assertSame('confirmed', $confirmed->validity_status);
        $this->assertSame('2026-12-01', $confirmed->effective_from->toDateString());
        $this->assertSame($notice, $confirmed->source_notice_url);
        $this->assertDatabaseHas('transport_route_fares', ['source_record_id' => '2', 'validity_status' => 'pending']);
        $changed = $importer->import($importer->parse($this->page(510)));
        $this->assertSame(1, $changed['created']);
        $this->assertSame(1, $changed['superseded']);
        $this->assertDatabaseCount('transport_route_fares', 212);
        $this->assertDatabaseHas('transport_route_fares', ['source_record_id' => '1', 'normal_fare' => '500.00',
            'validity_status' => 'superseded', 'is_active' => 0]);
        $this->assertDatabaseHas('transport_route_fares', ['source_record_id' => '1', 'normal_fare' => '510.00',
            'validity_status' => 'pending', 'is_active' => 1]);
        $this->expectException(\InvalidArgumentException::class);
        $importer->parse('<html>changed page structure</html>');
    }

    public function test_exact_match_requires_confirmed_direction_date_category_and_unambiguous_route(): void
    {
        $matcher = app(OfficialBusFareMatcher::class);
        $fare = ['id' => 1, 'origin_key' => 'kathmandu', 'destination_key' => 'pokhara',
            'route_details' => 'Kathmandu-Mugling-Pokhara', 'distance_km' => '200.00',
            'normal_fare' => '500.00', 'deluxe_fare' => '600.00', 'super_deluxe_fare' => '720.00',
            'currency' => 'NPR', 'validity_status' => 'confirmed', 'is_active' => true,
            'effective_from' => '2026-12-01', 'effective_to' => null, 'source_url' => DotmFareImporter::SOURCE_URL];

        $this->assertSame('600.00', $matcher->match([$fare], ' Kathmandu ', 'Pokhara', '2026-12-10', 'deluxe')['selected_amount']);
        $this->assertNull($matcher->match([$fare], 'Pokhara', 'Kathmandu', '2026-12-10'));
        $this->assertNull($matcher->match([$fare], 'Kathmandu', 'Pokhara', '2026-11-30'));
        $this->assertNull($matcher->match([array_replace($fare, ['validity_status' => 'pending'])], 'Kathmandu', 'Pokhara', '2026-12-10'));
        $this->assertNull($matcher->match([$fare, array_replace($fare, ['id' => 2, 'route_details' => 'Other road'])], 'Kathmandu', 'Pokhara', '2026-12-10'));
        $this->assertSame(1, $matcher->match([$fare, array_replace($fare, ['id' => 2, 'route_details' => 'Other road'])],
            'Kathmandu', 'Pokhara', '2026-12-10', 'normal', 'Kathmandu-Mugling-Pokhara')['id']);
    }

    public function test_changed_or_unavailable_source_logs_failure_and_keeps_previously_imported_rows(): void
    {
        $this->seed(RoadTransportModeSeeder::class);
        $importer = app(DotmFareImporter::class);
        $importer->import($importer->parse($this->page()));
        $file = tempnam(sys_get_temp_dir(), 'dotm-broken-');
        file_put_contents($file, '<html>Source changed</html>');
        Log::spy();

        try {
            $this->assertSame(1, Artisan::call('transport:import-dotm', ['--file' => $file]));
            $this->assertDatabaseCount('transport_route_fares', 211);
            Log::shouldHaveReceived('error')->once();
        } finally {
            unlink($file);
        }
    }

    public function test_itinerary_road_cost_prefers_exact_official_bus_route_then_uses_estimate(): void
    {
        $this->seed(RoadTransportModeSeeder::class);
        $this->mock(DistanceMatrixService::class)->shouldReceive('matrix')->andReturn([
            'distances' => [[0, 100000], [100000, 0]], 'durations' => [[0, 7200], [7200, 0]],
            'provider' => 'fixture', 'profile' => 'driving', 'distance_type' => 'road',
            'retrieved_at' => '2026-12-04T00:00:00+05:45',
        ]);
        $bus = TransportMode::where('mode_code', 'public-bus')->firstOrFail();
        $rate = $bus->rates()->whereNull('destination_id')->firstOrFail();
        $fallback = ['id' => $rate->id, 'destination' => null, 'method' => $rate->rate_method,
            'basis' => $rate->fare_basis, 'currency' => 'NPR', 'base' => $rate->base_fare,
            'per_km' => $rate->rate_per_km, 'minimum' => $rate->minimum_fare, 'source' => $rate->source_notes,
            'from' => '2026-12-01', 'to' => null, 'cost_kind' => 'passenger_fare', 'is_estimate' => true];
        $official = ['id' => 17, 'origin_key' => 'kathmandu', 'destination_key' => 'pokhara',
            'route_details' => 'Kathmandu-Pokhara', 'distance_km' => '100.00', 'normal_fare' => '500.00',
            'deluxe_fare' => '600.00', 'super_deluxe_fare' => '720.00', 'currency' => 'NPR',
            'validity_status' => 'confirmed', 'is_active' => true, 'effective_from' => '2026-12-01',
            'effective_to' => null, 'source_url' => DotmFareImporter::SOURCE_URL];
        $input = ['mode' => ['code' => 'public-bus', 'profile' => 'driving'], 'currency' => 'NPR',
            'travelers' => 2, 'destinations' => ['region-1' => ['label' => 'Kathmandu'], 'region-2' => ['label' => 'Pokhara']],
            'bus_category' => 'normal', 'official_bus_fares' => [$official], 'rates' => [$fallback]];
        $points = ['region-1' => ['latitude' => 27.7, 'longitude' => 85.3, 'destination' => 'region-1'],
            'region-2' => ['latitude' => 28.2, 'longitude' => 83.9, 'destination' => 'region-2']];

        [$matrix] = app(ItineraryRoadFares::class)->matrix($input, $points, ['2026-12-10' => []]);
        $this->assertSame(100000, $matrix->leg('region-1', 'region-2', '2026-12-10')['cost_minor']);
        $this->assertSame(17, $matrix->leg('region-1', 'region-2', '2026-12-10')['official_route_fare_id']);
        $this->assertSame(90000, $matrix->leg('region-2', 'region-1', '2026-12-10')['cost_minor']);
        // A listed fare that is not date-checked still prices the journey, both ways, marked as an estimate.
        $listed = array_replace($input, ['official_bus_fares' => [array_replace($official, ['validity_status' => 'pending', 'effective_from' => null])]]);
        [$listedMatrix] = app(ItineraryRoadFares::class)->matrix($listed, $points, ['2026-12-10' => []]);
        $this->assertSame(100000, $listedMatrix->leg('region-2', 'region-1', '2026-12-10')['cost_minor']);
        $this->assertTrue($listedMatrix->leg('region-2', 'region-1', '2026-12-10')['is_estimate']);
        $input['official_bus_fares'][0]['distance_km'] = '200.00';
        [$fallbackMatrix] = app(ItineraryRoadFares::class)->matrix($input, $points, ['2026-12-10' => []]);
        $this->assertSame(90000, $fallbackMatrix->leg('region-1', 'region-2', '2026-12-10')['cost_minor']);
        $localPoints = ['place-1' => ['latitude' => 27.7, 'longitude' => 85.3, 'destination' => 'region-2'],
            'place-2' => ['latitude' => 27.8, 'longitude' => 85.4, 'destination' => 'region-2']];
        [$localMatrix] = app(ItineraryRoadFares::class)->matrix($input, $localPoints, ['2026-12-10' => []]);
        $this->assertNull($localMatrix->leg('place-1', 'place-2', '2026-12-10')['cost_minor']);
        $mixedPoints = ['region-1' => $points['region-1'], 'place-1' => $localPoints['place-1']];
        [$mixedMatrix] = app(ItineraryRoadFares::class)->matrix($input, $mixedPoints, ['2026-12-10' => []]);
        $this->assertNull($mixedMatrix->leg('region-1', 'place-1', '2026-12-10')['cost_minor']);
    }
}
