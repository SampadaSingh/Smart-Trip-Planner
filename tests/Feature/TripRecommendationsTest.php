<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\InterestTag;
use App\Models\TrekkingRoute;
use App\Models\Trip;
use App\Models\User;
use App\Services\Recommendations\TripRecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\ItineraryFixture;
use Tests\Support\PlanningCatalogFixture;
use Tests\TestCase;

/**
 * Recommendations: a small varied set ranked from preferences and history, visited places kept,
 * equivalent existing trips reopened instead of copied, and costs only as the catalog states them.
 */
class TripRecommendationsTest extends TestCase
{
    use RefreshDatabase;

    private InterestTag $heritage;

    private InterestTag $lakes;

    private Destination $kathmandu;

    private Destination $pokhara;

    private TrekkingRoute $trek;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2));
        PlanningCatalogFixture::guard();
        $this->heritage = InterestTag::create(['name' => 'Fixture heritage', 'slug' => 'fixture-heritage', 'is_active' => true]);
        $this->lakes = InterestTag::create(['name' => 'Fixture lakes', 'slug' => 'fixture-lakes', 'is_active' => true]);
        $this->kathmandu = $this->destination('Kathmandu', 27.70, 85.32, $this->heritage);
        $this->pokhara = $this->destination('Pokhara', 28.21, 83.96, $this->lakes);
        $this->trek = TrekkingRoute::create(['name' => 'Fixture Ridge Trek', 'slug' => 'fixture-ridge', 'route_type' => 'trek', 'difficulty' => 'hard',
            'region' => 'Fixture Himal', 'max_altitude_m' => 4100, 'description' => 'A synthetic high trek.', 'is_active' => true]);
        foreach ([1, 2, 3] as $day) {
            $this->trek->stages()->create(['stage_order' => $day, 'day_number' => $day, 'travel_mode' => 'walk', 'from_name' => 'A'.$day, 'to_name' => 'B'.$day,
                'from_latitude' => 28.1, 'from_longitude' => 84.1, 'to_latitude' => 28.2, 'to_longitude' => 84.2]);
        }
    }

    private function destination(string $name, float $lat, float $lng, InterestTag $tag): Destination
    {
        $destination = Destination::create(['name' => $name, 'slug' => Str::slug($name), 'destination_type' => 'city', 'country_code' => 'NP',
            'is_active' => true, 'latitude' => $lat, 'longitude' => $lng]);
        $category = AttractionCategory::firstOrCreate(['slug' => 'fixture-sights'], ['name' => 'Fixture sights', 'is_active' => true]);
        foreach (range(1, 4) as $i) {
            Attraction::create(['name' => "{$name} sight {$i}", 'slug' => Str::slug($name).'-sight-'.$i, 'place_type' => 'attraction',
                'destination_id' => $destination->id, 'category_id' => $category->id, 'is_active' => true, 'latitude' => $lat, 'longitude' => $lng,
                'entrance_fee' => '200.00', 'fee_currency' => 'NPR', 'fee_basis' => 'per_person', 'quality_score' => 80, 'indoor_outdoor' => 'outdoor',
            ])->tags()->attach($tag->id, ['weight' => '1.0000']);
        }

        return $destination;
    }

    private function traveler(array $preferences = []): User
    {
        $user = ItineraryFixture::traveler();
        $user->defaultInterests()->attach($this->heritage->id, ['weight' => '1.00']);
        if ($preferences !== []) {
            $user->preferences()->create($preferences);
        }

        return $user;
    }

    private function cards(User $user): array
    {
        return collect(app(TripRecommendationService::class)->forUser($user->fresh()))->keyBy('key')->all();
    }

    public function test_ideas_are_ranked_by_interests_and_show_duration_budget_and_reasons(): void
    {
        $user = $this->traveler(['default_travel_pace' => 'relaxed', 'preferred_trek_difficulty' => 'easy']);

        $cards = app(TripRecommendationService::class)->forUser($user);

        $this->assertLessThanOrEqual(TripRecommendationService::LIMIT, count($cards));
        $keys = array_column($cards, 'key');
        $this->assertLessThan(array_search('destination-'.$this->pokhara->id, $keys, true), array_search('destination-'.$this->kathmandu->id, $keys, true),
            'The destination matching the traveller\'s interests ranks first.');
        $kathmandu = collect($cards)->firstWhere('key', 'destination-'.$this->kathmandu->id);
        $this->assertSame(2, $kathmandu['duration_days'], 'Four places at a relaxed pace of three a day.');
        $this->assertContains('Matches your interest in Fixture heritage', $kathmandu['reasons']);
        $this->assertSame('NPR 800 in recorded admission fees for 1 traveller (transport, lodging and meals extra)', $kathmandu['budget']);
        $this->assertSame(['destination_id' => $this->kathmandu->id, 'days' => 2], $kathmandu['action']['fields']);

        $trek = collect($cards)->firstWhere('key', 'trek-'.$this->trek->id);
        $this->assertSame(4, $trek['duration_days'], 'Three stages plus a spare day above 3,000 m.');
        $this->assertSame('hard', $trek['difficulty']);
        $this->assertContains('Graded hard, harder than your preferred easy level', $trek['reasons']);
        $this->assertSame('Not estimated: permits, lodging, food and guides are paid separately', $trek['budget']);
        $this->assertSame(route('treks.show', $this->trek), $trek['action']['url']);
    }

    public function test_a_verified_package_adds_its_published_price_and_lodging_but_is_one_idea_with_its_route(): void
    {
        TrekkingRoute::create(['name' => 'Fixture Ridge Package', 'slug' => 'ref-fixture-ridge', 'route_type' => 'trek', 'source_type' => 'web_reference',
            'linked_route_id' => $this->trek->id, 'readiness_status' => 'verified', 'is_active' => true, 'source_name' => 'Fixture Operator',
            'published_price' => 500, 'price_currency' => 'USD', 'accommodation_summary' => 'Teahouses']);

        $traveler = $this->traveler();
        $traveler->forceFill(['nationality' => 'foreigner'])->save();
        $cards = $this->cards($traveler);

        $this->assertSame(1, collect($cards)->where('kind', 'trek')->count());
        $trek = $cards['trek-'.$this->trek->id];
        $this->assertSame('Published package from USD 500 per person (Fixture Operator)', $trek['budget']);
        $this->assertSame('Teahouses', $trek['accommodation']);
    }

    public function test_history_keeps_visited_places_and_reopens_equivalent_trips_instead_of_copying_them(): void
    {
        $user = $this->traveler();
        $this->actingAs($user);
        $this->post(route('traveler.recommendations.plan'), ['destination_id' => $this->pokhara->id, 'days' => 2])->assertRedirect();
        Trip::where('user_id', $user->id)->sole()->forceFill(['start_date' => '2026-10-01', 'end_date' => '2026-10-02'])->save();

        $cards = $this->cards($user);
        $pokhara = $cards['destination-'.$this->pokhara->id];
        $this->assertContains('You have been here before; the catalog has places you can add this time', $pokhara['reasons'], 'Visited destinations are not excluded.');
        $this->assertFalse($cards['destination-'.$this->kathmandu->id]['existing']);

        // "View itinerary" on a new idea creates one trip; repeating it reopens the same trip.
        $this->post(route('traveler.recommendations.plan'), ['destination_id' => $this->kathmandu->id, 'days' => 2])->assertRedirect()->assertSessionHas('status');
        $trip = Trip::latest('id')->firstOrFail();
        $this->assertSame('Kathmandu in 2 days', $trip->title);
        $this->assertSame('city', $trip->trip_type);
        $this->assertSame([$this->kathmandu->id], $trip->destinations()->pluck('destinations.id')->all());
        $this->post(route('traveler.recommendations.plan'), ['destination_id' => $this->kathmandu->id, 'days' => 2])
            ->assertRedirect(route('traveler.trips.show', $trip));
        $this->assertSame(2, Trip::where('user_id', $user->id)->count());

        $card = $this->cards($user)['destination-'.$this->kathmandu->id];
        $this->assertTrue($card['existing']);
        $this->assertSame(route('traveler.trips.show', $trip), $card['action']['url']);

        $this->get(route('traveler.dashboard'))->assertOk()->assertSee('Recommended for you')
            ->assertSee('data-recommendation="destination-'.$this->kathmandu->id.'"', false)->assertSee('Opens your saved trip');
    }

    public function test_plan_endpoint_is_owner_scoped_and_validated(): void
    {
        $this->post(route('traveler.recommendations.plan'), ['destination_id' => $this->kathmandu->id, 'days' => 2])->assertRedirect(route('login'));

        $user = $this->traveler();
        $this->actingAs($user)->post(route('traveler.recommendations.plan'), ['destination_id' => $this->kathmandu->id, 'days' => 9])->assertSessionHasErrors('days');
        $this->kathmandu->update(['is_active' => false]);
        $this->actingAs($user)->post(route('traveler.recommendations.plan'), ['destination_id' => $this->kathmandu->id, 'days' => 2])->assertNotFound();
        $this->assertSame(0, Trip::count());

        // Another traveller's equivalent trip is never reused.
        $this->kathmandu->update(['is_active' => true]);
        $other = $this->traveler();
        $this->actingAs($other)->post(route('traveler.recommendations.plan'), ['destination_id' => $this->kathmandu->id, 'days' => 1]);
        $this->actingAs($user)->post(route('traveler.recommendations.plan'), ['destination_id' => $this->kathmandu->id, 'days' => 1]);
        $this->assertSame(1, Trip::where('user_id', $user->id)->count());
        $this->assertSame(1, Trip::where('user_id', $other->id)->count());
        $this->assertSame('Kathmandu in 1 day', Trip::where('user_id', $user->id)->value('title'));
    }
}
