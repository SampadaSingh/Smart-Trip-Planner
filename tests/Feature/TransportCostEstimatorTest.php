<?php

namespace Tests\Feature;

use App\Algorithms\Haversine;
use App\Models\Destination;
use App\Models\TransportMode;
use App\Services\Planning\ItineraryRoadFares;
use App\Services\Planning\TransportCostEstimator;
use Database\Seeders\DestinationSeeder;
use Database\Seeders\RoadTransportModeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransportCostEstimatorTest extends TestCase
{
    use RefreshDatabase;

    private function rate(string $code): array
    {
        $rate = TransportMode::where('mode_code', $code)->firstOrFail()->rates()->whereNull('destination_id')->firstOrFail();

        return ['method' => $rate->rate_method, 'basis' => $rate->fare_basis, 'currency' => $rate->currency,
            'base' => $rate->base_fare, 'per_km' => $rate->rate_per_km, 'minimum' => $rate->minimum_fare,
            'fuel_price' => $rate->fuel_price_per_liter, 'fuel_consumption' => $rate->fuel_liters_per_100km,
            'capacity' => $rate->capacity_per_vehicle, 'cost_kind' => $rate->cost_kind,
            'is_estimate' => $rate->is_estimate, 'source' => $rate->source_notes];
    }

    public function test_seeded_costs_distinguish_free_vehicle_operating_and_per_passenger_fares(): void
    {
        $this->seed([DestinationSeeder::class, RoadTransportModeSeeder::class]);
        $costs = app(TransportCostEstimator::class);

        $this->assertSame(0, $costs->estimate($this->rate('walking'), 10000, 5, 'NPR')['cost_minor']);
        $this->assertSame(0, $costs->estimate($this->rate('bicycle'), 10000, 5, 'NPR')['cost_minor']);
        $this->assertSame(6000, $costs->estimate($this->rate('motorcycle-scooter'), 10000, 2, 'NPR')['cost_minor']);
        $this->assertNull($costs->estimate($this->rate('motorcycle-scooter'), 10000, 3, 'NPR'));
        $this->assertSame(16000, $costs->estimate($this->rate('private-car'), 10000, 4, 'NPR')['cost_minor']);
        $this->assertNull($costs->estimate($this->rate('private-car'), 10000, 5, 'NPR'));
        $this->assertSame(7500, $costs->estimate($this->rate('public-bus'), 5000, 3, 'NPR')['cost_minor']);
        $this->assertSame(27000, $costs->estimate($this->rate('public-bus'), 20000, 3, 'NPR')['cost_minor']);
        $this->assertSame(30000, $costs->estimate($this->rate('kathmandu-day-taxi'), 2000, 4, 'NPR')['cost_minor']);
        $kathmandu = Destination::where('name', 'Kathmandu')->firstOrFail();
        $local = TransportMode::where('mode_code', 'public-bus')->firstOrFail()->rates()->where('destination_id', $kathmandu->id)->sole();
        $localRate = $this->rate('public-bus');
        $localRate['method'] = $local->rate_method;
        $localRate['base'] = $local->base_fare;
        $localRate['per_km'] = $local->rate_per_km;
        $localRate['minimum'] = $local->minimum_fare;
        $this->assertSame(6600, $costs->estimate($localRate, 10000, 2, 'NPR')['cost_minor']);
        $this->assertSame(5000, $costs->estimate($localRate, 2000, 2, 'NPR')['cost_minor']);
        $taxi = $this->rate('kathmandu-day-taxi');
        $taxi['minimum'] = '200.00';
        $this->assertSame(20000, $costs->estimate($taxi, 1000, 4, 'NPR')['cost_minor']);
    }

    public function test_price_changes_and_missing_evidence_change_the_estimate_safely(): void
    {
        $this->seed(RoadTransportModeSeeder::class);
        $costs = app(TransportCostEstimator::class);
        $car = $this->rate('private-car');
        $car['fuel_price'] = '250.00';

        $this->assertSame(20000, $costs->estimate($car, 10000, 2, 'NPR')['cost_minor']);
        $car['source'] = null;
        $this->assertNull($costs->estimate($car, 10000, 2, 'NPR'));
        $car['source'] = 'Reviewed planning assumption';
        $car['fuel_consumption'] = null;
        $this->assertNull($costs->estimate($car, 10000, 2, 'NPR'));
        $this->assertNull($costs->estimate($this->rate('private-car'), 10000, 2, 'USD'));
    }

    public function test_estimated_mode_matrix_uses_configured_speed_distance_and_local_bus_price_without_road_geometry(): void
    {
        $this->seed([DestinationSeeder::class, RoadTransportModeSeeder::class]);
        $destination = Destination::where('name', 'Kathmandu')->firstOrFail();
        $region = 'region-'.$destination->id;
        $points = ['a' => ['latitude' => 27.7, 'longitude' => 85.3, 'destination' => $region],
            'b' => ['latitude' => 27.7, 'longitude' => 85.31, 'destination' => $region]];
        foreach (['walking', 'bicycle', 'motorcycle-scooter', 'public-bus'] as $code) {
            $mode = TransportMode::where('mode_code', $code)->firstOrFail();
            $rates = $mode->rates->map(fn ($rate) => [
                'id' => $rate->id, 'destination' => $rate->destination_id === null ? null : 'region-'.$rate->destination_id,
                'method' => $rate->rate_method, 'basis' => $rate->fare_basis, 'currency' => $rate->currency,
                'base' => $rate->base_fare, 'per_km' => $rate->rate_per_km, 'minimum' => $rate->minimum_fare,
                'fuel_price' => $rate->fuel_price_per_liter, 'fuel_consumption' => $rate->fuel_liters_per_100km,
                'capacity' => $rate->capacity_per_vehicle, 'cost_kind' => $rate->cost_kind,
                'is_estimate' => $rate->is_estimate, 'source' => $rate->source_notes,
                'from' => $rate->effective_from?->toDateString(), 'to' => null,
            ])->all();
            $input = ['mode' => ['code' => $code, 'profile' => null,
                'estimated_speed_kph' => $mode->estimated_speed_kph, 'distance_factor' => $mode->distance_factor],
                'currency' => 'NPR', 'travelers' => 2, 'rates' => $rates];
            $modePoints = $points;
            if ($code === 'public-bus') {
                $modePoints['a']['destination'] = null;
                $input['destinations'] = [$region => ['latitude' => $destination->latitude, 'longitude' => $destination->longitude]];
            }
            [$matrix] = app(ItineraryRoadFares::class)->matrix($input, $modePoints, ['2026-12-10' => []]);
            $leg = $matrix->leg('a', 'b', '2026-12-10');
            $meters = (int) ceil(Haversine::meters(27.7, 85.3, 27.7, 85.31) * (float) $mode->distance_factor);
            $this->assertSame('estimated', $matrix->source['distance_type']);
            $this->assertSame($meters, $leg['meters']);
            $this->assertSame((int) ceil($meters * 3.6 / (float) $mode->estimated_speed_kph), $leg['seconds']);
            $this->assertSame($code === 'walking' || $code === 'bicycle' ? 0 : true,
                $code === 'walking' || $code === 'bicycle' ? $leg['cost_minor'] : $leg['cost_minor'] > 0);
            $this->assertNotSame('osrm', $matrix->source['provider']);
            if ($code === 'public-bus') {
                $far = $modePoints;
                $far['a']['latitude'] = 26.7;
                [$farMatrix] = app(ItineraryRoadFares::class)->matrix($input, $far, ['2026-12-10' => []]);
                $this->assertNull($farMatrix->leg('a', 'b', '2026-12-10')['cost_minor']);
            }
        }
    }
}
