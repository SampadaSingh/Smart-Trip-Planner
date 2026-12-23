<?php

namespace Tests\Feature;

use App\Models\TransportMode;
use App\Models\User;
use Database\Seeders\RoadTransportModeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoadTransportModeSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_modes_have_distinct_pricing_and_label_modes_without_road_profiles_as_estimates(): void
    {
        $this->seed(RoadTransportModeSeeder::class);

        $car = TransportMode::where('mode_code', 'private-car')->firstOrFail();
        $bus = TransportMode::where('mode_code', 'public-bus')->firstOrFail();
        $hire = TransportMode::where('mode_code', 'hired-car')->firstOrFail();
        $this->assertTrue($car->isSupported());
        $this->assertTrue($bus->isSupported());
        $this->assertNull($bus->routing_profile);
        $this->assertSame('20.00', $bus->estimated_speed_kph);
        $this->assertTrue($hire->isSupported());
        $this->assertDatabaseHas('transport_rates', [
            'transport_mode_id' => $car->id, 'rate_method' => 'per_km', 'fare_basis' => 'per_vehicle',
            'fuel_price_per_liter' => '200.00', 'fuel_liters_per_100km' => '8.00',
        ]);
        $this->assertDatabaseHas('transport_rates', ['transport_mode_id' => $bus->id, 'fare_basis' => 'per_person']);
        $this->assertDatabaseMissing('transport_rates', ['transport_mode_id' => $hire->id]);
        foreach (['walking', 'bicycle', 'motorcycle-scooter', 'private-car', 'kathmandu-day-taxi', 'public-bus'] as $code) {
            $this->assertDatabaseHas('transport_modes', ['mode_code' => $code, 'is_active' => 1]);
        }

        $this->actingAs(User::factory()->create())->get(route('traveler.trips.create'))
            ->assertSee('Private car')->assertSee('Bus')->assertSee('Bike / scooter')
            ->assertDontSee('Hired car');
        $this->get(route('traveler.profile'))->assertSee('Public bus');
    }

    public function test_reseeding_preserves_curated_changes(): void
    {
        $this->seed(RoadTransportModeSeeder::class);
        $car = TransportMode::where('mode_code', 'private-car')->firstOrFail();
        $rate = $car->rates()->sole();
        $car->update(['description' => 'Administrator reviewed description']);
        $rate->update(['is_active' => false]);

        $this->seed(RoadTransportModeSeeder::class);

        $this->assertSame('Administrator reviewed description', $car->fresh()->description);
        $this->assertFalse($rate->fresh()->is_active);
        $this->assertDatabaseCount('transport_modes', 7);
        $this->assertDatabaseCount('transport_rates', 6);
    }

    public function test_a_new_road_mode_can_be_saved_on_a_trip_draft(): void
    {
        $this->travelTo('2026-12-01');
        $this->seed(RoadTransportModeSeeder::class);
        $bus = TransportMode::where('mode_code', 'kathmandu-day-taxi')->firstOrFail();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('traveler.trips.store'), [
            'title' => 'Bus trip draft', 'trip_type' => 'intercity',
            'start_date' => '2026-12-10', 'end_date' => '2026-12-11',
            'timezone' => 'Asia/Kathmandu', 'traveler_count' => 1,
            'budget_flexibility' => 'strict', 'route_type' => 'open',
            'daily_start_time' => '08:00', 'daily_end_time' => '18:00',
            'transport_mode_ids' => [$bus->id],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('trip_transport_modes', [
            'trip_id' => $user->trips()->sole()->id, 'transport_mode_id' => $bus->id,
        ]);
    }
}
