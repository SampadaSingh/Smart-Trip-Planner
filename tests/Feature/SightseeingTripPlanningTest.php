<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\GenerationRun;
use App\Models\InterestTag;
use App\Models\TrekkingRoute;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\ItineraryFixture;
use Tests\Support\PlanningCatalogFixture;
use Tests\TestCase;

/**
 * Regular sightseeing trips through the existing pipeline (scoring, filtering, nearest neighbour, day
 * allocation, timing, costs) for multi-day city trips and a short town trip. Uses synthetic places that
 * borrow real town names only for readability; trek data must never appear in these plans.
 */
class SightseeingTripPlanningTest extends TestCase
{
    use RefreshDatabase;

    private const MATRIX = 'https://itinerary.example/table/v1/driving/*';

    private array $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2));
        config(['geographic.providers.osrm.url' => 'https://itinerary.example',
            'geographic.providers.osrm.interval' => 0, 'geographic.retries' => 0]);
        Cache::flush();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([self::MATRIX => function (Request $request) {
            $points = explode(';', urldecode(basename(parse_url($request->url(), PHP_URL_PATH))));

            return Http::response(ItineraryFixture::matrix(count($points)));
        }]);
        $this->catalog = ItineraryFixture::catalog();
        // A trek that passes through a sightseeing town must never be pulled into a sightseeing plan.
        $trek = TrekkingRoute::create(['name' => 'Fixture Valley Trek', 'slug' => 'fixture-valley', 'route_type' => 'trek', 'difficulty' => 'moderate', 'is_active' => true]);
        $trek->stages()->create(['stage_order' => 1, 'day_number' => 1, 'travel_mode' => 'walk', 'from_name' => 'Bandipur', 'to_name' => 'Ramkot',
            'from_latitude' => 27.94, 'from_longitude' => 84.41, 'to_latitude' => 27.96, 'to_longitude' => 84.39, 'walking_duration_minutes' => 180]);
    }

    private function destination(string $name, string $type, float $lat, float $lng, int $places, ?InterestTag $tag = null): Destination
    {
        $destination = Destination::create(['name' => $name, 'slug' => Str::slug($name), 'destination_type' => $type, 'country_code' => 'NP',
            'is_active' => true, 'latitude' => $lat, 'longitude' => $lng]);
        $category = AttractionCategory::firstOrCreate(['slug' => 'fixture-sights'], ['name' => 'Fixture sights', 'is_active' => true]);
        foreach (range(1, $places) as $i) {
            $place = Attraction::create([
                'name' => "{$name} sight {$i} (synthetic)", 'slug' => Str::slug($name).'-sight-'.$i, 'place_type' => 'attraction',
                'destination_id' => $destination->id, 'category_id' => $category->id, 'is_active' => true,
                'verification_status' => 'verified', 'last_verified_at' => today(),
                'latitude' => $lat + 0.004 * $i, 'longitude' => $lng + ($i % 2 ? 0.003 : -0.003) * $i, 'coordinate_source' => 'administrator',
                'coordinate_notes' => PlanningCatalogFixture::EVIDENCE, 'coordinates_verified_at' => today(),
                'description' => PlanningCatalogFixture::EVIDENCE, 'estimated_visit_minutes' => 60, 'duration_source_notes' => PlanningCatalogFixture::EVIDENCE,
                'entrance_fee' => '100.00', 'fee_currency' => 'NPR', 'fee_basis' => 'per_person', 'fee_source_notes' => PlanningCatalogFixture::EVIDENCE,
                'accessibility_notes' => PlanningCatalogFixture::EVIDENCE, 'hours_status' => 'reviewed', 'hours_timezone' => 'Asia/Kathmandu',
                'hours_source_notes' => PlanningCatalogFixture::EVIDENCE, 'hours_verified_at' => today(), 'quality_score' => 90 - $i,
            ]);
            if ($tag) {
                $place->tags()->attach($tag->id, ['weight' => '0.9000']);
            }
            foreach (range(0, 6) as $day) {
                $place->weeklyHours()->create(['day_of_week' => $day, 'opens_at' => '08:00', 'closes_at' => '18:00']);
            }
        }

        return $destination;
    }

    private function plan(User $traveler, Destination $destination, string $start, string $end, array $overrides = []): array
    {
        $this->actingAs($traveler)->post(route('traveler.trips.store'), ItineraryFixture::draft($this->catalog, array_replace([
            'title' => $destination->name.' sightseeing', 'start_date' => $start, 'end_date' => $end, 'destination_ids' => [$destination->id],
            'budget_amount' => '20000.00', 'daily_start_time' => '08:00', 'daily_end_time' => '18:00',
            'start_latitude' => (string) $destination->latitude, 'start_longitude' => (string) $destination->longitude,
        ], $overrides)))->assertRedirect()->assertSessionHasNoErrors();
        $trip = Trip::latest('id')->firstOrFail();
        $this->post(route('traveler.itineraries.store', $trip), ['input_revision' => $trip->input_revision, 'idempotency_key' => (string) Str::uuid()])
            ->assertRedirect()->assertSessionHasNoErrors();
        Queue::connection('itineraries')->pop()->fire();
        $run = GenerationRun::where('trip_id', $trip->id)->latest('id')->firstOrFail();
        $this->assertSame('succeeded', $run->status, json_encode($run->diagnostics));

        return [$trip, DB::table('itinerary_versions')->find($run->result_version_id), $run];
    }

    /** @return array<int, list<object>> attraction stops per day number, in visit order */
    private function visits(object $version): array
    {
        return DB::table('itinerary_stops')->join('itinerary_days', 'itinerary_days.id', '=', 'itinerary_stops.itinerary_day_id')
            ->where('itinerary_days.itinerary_version_id', $version->id)->where('itinerary_stops.stop_type', 'attraction')
            ->orderBy('itinerary_days.day_number')->orderBy('itinerary_stops.stop_order')
            ->get(['itinerary_days.day_number', 'itinerary_stops.*'])->groupBy('day_number')->map->values()->all();
    }

    private function assertOrderedWithinDays(array $visits): void
    {
        foreach ($visits as $day => $stops) {
            $orders = collect($stops)->pluck('stop_order')->all();
            $this->assertSame($orders, collect($orders)->sort()->values()->all(), "Day {$day} stops keep their order.");
            $times = collect($stops)->pluck('planned_arrival')->filter()->all();
            $sorted = $times;
            sort($sorted);
            $this->assertSame($sorted, $times, "Day {$day} arrivals run forwards in time.");
        }
    }

    public function test_kathmandu_multi_day_trip_spreads_places_across_days_within_the_pace_limit(): void
    {
        $kathmandu = $this->destination('Kathmandu', 'city', 27.7000, 85.3200, 8);

        [$trip, $version] = $this->plan(ItineraryFixture::traveler(), $kathmandu, '2026-12-10', '2026-12-11');

        $visits = $this->visits($version);
        $this->assertSame(2, DB::table('itinerary_days')->where('itinerary_version_id', $version->id)->count());
        $this->assertCount(2, $visits, 'Both days have sightseeing.');
        foreach ($visits as $stops) {
            $this->assertLessThanOrEqual(5, count($stops), 'Balanced pace holds at most five places a day.');
        }
        $this->assertOrderedWithinDays($visits);
        $all = collect($visits)->flatten(1);
        $this->assertSame($all->count(), $all->pluck('attraction_id')->unique()->count(), 'No place is visited twice.');
        $this->assertLessThanOrEqual(20000, (float) $version->total_estimated_cost);
        $this->assertSame(0, DB::table('itinerary_stops')->whereNotNull('trekking_stage_id')->count(), 'Trek stages are never used for sightseeing.');
        $this->assertSame(0, DB::table('itinerary_days')->where('itinerary_version_id', $version->id)->where('day_type', 'trek_stage')->count());

        $this->get(route('traveler.itineraries.show', [$trip, $version->id]))->assertOk()
            ->assertSee('Kathmandu sight 1 (synthetic)')->assertSee('Entry fee')->assertDontSee('Fixture Valley Trek');
        $this->get(route('traveler.trips.index'))->assertOk()->assertSee('data-trip-card="'.$trip->id.'"', false)
            ->assertSee('Sightseeing')->assertSee('2 days')->assertSee('Estimated')->assertSee('View itinerary');
    }

    public function test_pokhara_relaxed_trip_keeps_three_places_a_day_and_matches_interests(): void
    {
        $lakes = InterestTag::create(['name' => 'Fixture lakes', 'slug' => 'fixture-lakes', 'is_active' => true]);
        $pokhara = $this->destination('Pokhara', 'city', 28.2100, 83.9600, 10, $lakes);

        [, $version, $run] = $this->plan(ItineraryFixture::traveler(), $pokhara, '2026-12-10', '2026-12-12', [
            'travel_pace' => 'relaxed', 'interests' => [['tag_id' => $lakes->id, 'weight' => '1']],
        ]);

        $visits = $this->visits($version);
        $this->assertCount(3, $visits);
        foreach ($visits as $stops) {
            $this->assertLessThanOrEqual(3, count($stops), 'Relaxed pace holds at most three places a day.');
        }
        $this->assertOrderedWithinDays($visits);
        $this->assertEquals(1.0, array_values($run->input_snapshot['interests'])[0]);
        $this->assertSame('relaxed', $run->input_snapshot['pace']);
    }

    public function test_bandipur_short_trip_fits_in_one_day_and_respects_a_tight_budget(): void
    {
        $bandipur = $this->destination('Bandipur', 'town', 27.9400, 84.4100, 6);

        [$trip, $version] = $this->plan(ItineraryFixture::traveler(), $bandipur, '2026-12-10', '2026-12-10', [
            'budget_amount' => '900.00', 'budget_flexibility' => 'strict', 'traveler_count' => 2,
        ]);

        $visits = $this->visits($version);
        $this->assertSame([1], array_keys($visits));
        $this->assertGreaterThanOrEqual(1, count($visits[1]));
        $this->assertLessThanOrEqual(900, (float) $version->total_estimated_cost, 'A strict budget is never exceeded.');
        $this->assertSame(0, DB::table('itinerary_stops')->whereNotNull('trekking_stage_id')->count());

        // The saved sightseeing itinerary exports to the print view with its day-wise stops and costs.
        $print = $this->get(route('traveler.itineraries.print', [$trip, $version->id]))->assertOk()
            ->assertSee('Bandipur sightseeing')->assertSee('Day-by-day plan')->assertSee('Bandipur sight 1 (synthetic)')
            ->assertSee('Budget summary')->assertSee('Entry fee')->assertDontSee('Fixture Valley Trek');
        $this->assertSame(1, substr_count($print->getContent(), 'data-print-day'));
    }
}
