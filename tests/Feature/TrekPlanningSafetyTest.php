<?php

namespace Tests\Feature;

use App\Models\GenerationRun;
use App\Models\TrekkingRoute;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\ItineraryFixture;
use Tests\TestCase;

/**
 * Trek itineraries follow the stored stages in order, add acclimatisation where the ascent needs it,
 * warn instead of compressing unsafe schedules, and show lodging, meals and a published package price
 * only from an administrator-verified reference package, kept apart from estimates and expenses.
 */
class TrekPlanningSafetyTest extends TestCase
{
    use RefreshDatabase;

    private TrekkingRoute $route;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2));
        Http::preventStrayRequests();
        $this->route = TrekkingRoute::create(['name' => 'Safety Ridge Trek', 'slug' => 'safety-ridge', 'route_type' => 'trek', 'difficulty' => 'hard',
            'region' => 'Fixture Himal', 'start_name' => 'Fixture Gate', 'end_name' => 'Fixture Gate', 'max_altitude_m' => 4100, 'is_active' => true]);
        $points = ['Fixture Gate' => [28.10, 84.10], 'Pine Camp' => [28.15, 84.12], 'High Hut' => [28.20, 84.15], 'Top Camp' => [28.25, 84.18]];
        foreach ([
            [1, 'Fixture Gate', 'Pine Camp', 2900, 300],
            [2, 'Pine Camp', 'High Hut', 3800, 300],
            [3, 'High Hut', 'Top Camp', 4100, 240],
            [4, 'Top Camp', 'Fixture Gate', 2000, 420],
        ] as [$day, $from, $to, $altitude, $minutes]) {
            $this->route->stages()->create(['stage_order' => $day, 'day_number' => $day, 'travel_mode' => 'walk',
                'from_name' => $from, 'to_name' => $to, 'from_latitude' => $points[$from][0], 'from_longitude' => $points[$from][1],
                'to_latitude' => $points[$to][0], 'to_longitude' => $points[$to][1], 'overnight_altitude_m' => $altitude,
                'max_altitude_m' => $altitude, 'walking_duration_minutes' => $minutes, 'geometry_source' => 'straight_line']);
        }
    }

    private function verifiedPackage(): TrekkingRoute
    {
        $package = TrekkingRoute::create(['name' => 'Fixture Ridge Package', 'slug' => 'ref-fixture-ridge', 'route_type' => 'trek',
            'source_type' => 'web_reference', 'linked_route_id' => $this->route->id, 'readiness_status' => 'verified', 'last_verified_at' => '2026-12-01',
            'source_name' => 'Fixture Operator (published itinerary)', 'source_url' => 'https://reference.test/treks/fixture-ridge',
            'published_price' => 500, 'price_currency' => 'USD', 'price_basis' => 'Published per-person price',
            'accommodation_summary' => 'Teahouses', 'meals_summary' => 'Three meals a day', 'inclusions' => ['Synthetic permit'],
            'exclusions' => ['Synthetic insurance'], 'is_active' => false]);
        foreach ([[1, 'Pine Camp', 'Teahouse', 'Lunch and dinner'], [2, 'High Hut', 'Mountain lodge', 'Breakfast, lunch and dinner'],
            [3, 'High Hut', 'Mountain lodge', 'Breakfast, lunch and dinner'], [4, 'Top Camp', 'Tented camp', 'Breakfast and dinner']] as [$day, $to, $lodging, $meals]) {
            $package->stages()->create(['stage_order' => $day, 'day_number' => $day, 'travel_mode' => 'walk', 'to_name' => $to,
                'accommodation' => $lodging, 'meals' => $meals]);
        }

        return $package;
    }

    private function trip(User $traveler, array $preferences = []): Trip
    {
        if ($preferences !== []) {
            $traveler->preferences()->updateOrCreate([], $preferences);
        }
        $this->actingAs($traveler)->post(route('treks.plan', $this->route))->assertRedirect()->assertSessionHasNoErrors();

        return Trip::latest('id')->firstOrFail();
    }

    private function generate(Trip $trip): GenerationRun
    {
        $key = (string) Str::uuid();
        $this->post(route('traveler.itineraries.store', $trip), ['input_revision' => $trip->input_revision, 'idempotency_key' => $key,
            'generation_head' => GenerationRun::where('trip_id', $trip->id)->max('id')])->assertRedirect()->assertSessionHasNoErrors();
        $job = Queue::connection('itineraries')->pop();
        $job?->fire();
        $run = GenerationRun::where('trip_id', $trip->id)->latest('id')->firstOrFail();
        $this->assertSame('succeeded', $run->status, json_encode($run->diagnostics));

        return $run;
    }

    public function test_stage_order_is_kept_and_a_spare_day_becomes_acclimatisation_after_the_first_high_overnight(): void
    {
        $trip = $this->trip(ItineraryFixture::traveler());
        $this->assertSame(5, (int) $trip->start_date->diffInDays($trip->end_date) + 1, 'High treks get one spare day.');

        $run = $this->generate($trip);

        $days = DB::table('itinerary_days')->where('itinerary_version_id', $run->result_version_id)->orderBy('day_number')->get();
        $this->assertSame([
            'Fixture Gate → Pine Camp',
            'Pine Camp → High Hut',
            'Extra acclimatisation day at High Hut (a spare day from your trip length)',
            'High Hut → Top Camp',
            'Top Camp → Fixture Gate',
        ], $days->pluck('title')->all());
        $this->assertSame(['trek_stage', 'trek_stage', 'rest', 'trek_stage', 'trek_stage'], $days->pluck('day_type')->all());
        $this->assertStringContainsString('Altitude: route day 2 raises the sleeping altitude by 900 m to 3,800 m', implode(' ', $run->diagnostics['assumptions']));
        $this->assertSame(0.0, (float) DB::table('itinerary_versions')->where('id', $run->result_version_id)->value('total_estimated_cost'),
            'No trek costs are invented.');
    }

    public function test_no_extra_day_is_added_when_the_trip_has_no_spare_days_and_the_route_already_rests(): void
    {
        $this->route->stages()->where('day_number', 3)->update(['travel_mode' => 'rest', 'to_name' => 'High Hut', 'to_latitude' => 28.20, 'to_longitude' => 84.15, 'overnight_altitude_m' => 3800]);
        $this->route->stages()->where('day_number', 4)->update(['from_name' => 'High Hut', 'from_latitude' => 28.20, 'from_longitude' => 84.15]);
        $trip = $this->trip(ItineraryFixture::traveler());

        $run = $this->generate($trip);

        $titles = DB::table('itinerary_days')->where('itinerary_version_id', $run->result_version_id)->orderBy('day_number')->pluck('title')->all();
        $this->assertStringStartsWith('Rest and acclimatisation day at High Hut', $titles[2]);
        $this->assertStringStartsWith('Spare day at Fixture Gate', $titles[4], 'The route already rests at altitude, so the spare day stays at the end.');
        $this->assertSame(0, collect($titles)->filter(fn ($title) => str_starts_with($title, 'Extra acclimatisation'))->count());
    }

    public function test_unsafe_requests_are_refused_with_a_reason_instead_of_a_compressed_plan(): void
    {
        $traveler = ItineraryFixture::traveler();
        $easy = $this->trip($traveler, ['preferred_trek_difficulty' => 'easy']);
        $this->post(route('traveler.itineraries.store', $easy), ['input_revision' => $easy->input_revision, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors(['generation' => 'Safety Ridge Trek is graded hard, but your profile asks for easy treks. Choose an easier route, or change your trek difficulty preference if you are prepared for long days at altitude.']);

        $traveler->preferences()->update(['preferred_trek_difficulty' => null]);
        $short = $this->trip($traveler);
        $short->forceFill(['end_date' => $short->start_date->copy()->addDays(2)])->save();
        $this->post(route('traveler.itineraries.store', $short), ['input_revision' => $short->input_revision, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors('generation');

        $this->route->stages()->where('day_number', 4)->update(['to_latitude' => null, 'to_longitude' => null]);
        $unplaced = $this->trip($traveler);
        $this->post(route('traveler.itineraries.store', $unplaced), ['input_revision' => $unplaced->input_revision, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors(['generation' => 'Safety Ridge Trek has stops without map positions. An administrator must place them before it can be planned.']);
        $this->assertDatabaseCount('itinerary_versions', 0);
    }

    public function test_a_route_above_the_profile_difficulty_is_planned_with_a_visible_warning(): void
    {
        $trip = $this->trip(ItineraryFixture::traveler(), ['preferred_trek_difficulty' => 'moderate']);

        $run = $this->generate($trip);

        $this->assertContains('Difficulty: this route is graded hard, above the moderate level in your profile. Train for long walking days before you go.', $run->diagnostics['assumptions']);
    }

    public function test_verified_package_supplies_lodging_meals_and_a_separate_published_price(): void
    {
        $this->verifiedPackage();
        $traveler = ItineraryFixture::traveler();
        $traveler->forceFill(['nationality' => 'foreigner'])->save();
        $trip = $this->trip($traveler);
        $trip->forceFill(['traveler_count' => 2])->save();

        $run = $this->generate($trip);

        $days = DB::table('itinerary_days')->where('itinerary_version_id', $run->result_version_id)->orderBy('day_number')->get();
        $this->assertSame('Overnight Pine Camp · 2,900 m · Lodging: Teahouse · Meals: Lunch and dinner', $days[0]->notes);
        $this->assertStringContainsString('Lodging: Mountain lodge', $days[1]->notes);
        $this->assertStringContainsString('Lodging: Tented camp', $days[3]->notes, 'Days are matched by overnight stop in published order.');
        $this->assertSame(0.0, (float) DB::table('itinerary_versions')->where('id', $run->result_version_id)->value('total_estimated_cost'),
            'The published package price is never added to the estimate.');

        $this->get(route('traveler.itineraries.show', [$trip, $run->result_version_id]))->assertOk()
            ->assertSee('data-trek-package', false)->assertSee('USD 500.00')->assertSee('USD 1,000.00 for 2 travellers')
            ->assertSee('not converted')->assertSee('Mountain lodge')->assertSee('Your actual expenses');

        // The trek catalog card shows the verified package price; My trips opens the saved itinerary.
        $this->get(route('treks.index'))->assertOk()->assertSee('trip-card', false)->assertSee('USD 500')->assertSee('per person · published package');
        $this->get(route('traveler.trips.index'))->assertOk()->assertSee('data-trip-card="'.$trip->id.'"', false)
            ->assertSee(route('traveler.itineraries.show', [$trip, $run->result_version_id]), false)->assertSee('Draft itinerary')->assertSee('trek costs not estimated');

        // An unverified package is never used.
        TrekkingRoute::where('slug', 'ref-fixture-ridge')->update(['readiness_status' => 'imported']);
        $trip->forceFill(['traveler_count' => 3])->save();
        $trip->increment('input_revision');
        $fresh = $this->generate($trip->fresh());
        $this->assertNull(json_decode(DB::table('itinerary_versions')->where('id', $fresh->result_version_id)->value('algorithm_summary_json'), true)['package']);
        $this->assertStringNotContainsString('Lodging', (string) DB::table('itinerary_days')->where('itinerary_version_id', $fresh->result_version_id)->where('day_number', 1)->value('notes'));
    }

    public function test_repeating_an_unchanged_request_reuses_the_saved_proposal_and_never_replaces_the_active_version(): void
    {
        $trip = $this->trip(ItineraryFixture::traveler());
        $first = $this->generate($trip);
        $this->post(route('traveler.itineraries.activate', [$trip, $first->result_version_id]), ['input_revision' => $trip->input_revision, 'expected_active' => null])
            ->assertRedirect();

        $this->post(route('traveler.itineraries.store', $trip), ['input_revision' => $trip->input_revision, 'idempotency_key' => (string) Str::uuid(),
            'generation_head' => $first->id])->assertRedirect(route('traveler.itineraries.run', [$trip, $first]));

        $this->assertSame(1, GenerationRun::where('trip_id', $trip->id)->count());
        $this->assertDatabaseCount('itinerary_versions', 1);
        $this->assertSame('active', DB::table('itinerary_versions')->where('id', $first->result_version_id)->value('status'));
    }

    public function test_print_view_exports_the_saved_trek_for_its_owner_only(): void
    {
        $this->verifiedPackage();
        $owner = ItineraryFixture::traveler();
        $owner->forceFill(['nationality' => 'foreigner'])->save();
        $trip = $this->trip($owner);
        $run = $this->generate($trip);
        $url = route('traveler.itineraries.print', [$trip, $run->result_version_id]);

        $this->get(route('traveler.itineraries.show', [$trip, $run->result_version_id]))->assertSee($url, false);
        $response = $this->get($url)->assertOk()
            ->assertSee('Print or save as PDF')->assertSee('Day-by-day plan')->assertSee('Safety Ridge Trek')
            ->assertSee('Extra acclimatisation day at High Hut')->assertSee('Mountain lodge')->assertSee('Breakfast, lunch and dinner')
            ->assertSee('Published package')->assertSee('USD 500.00')->assertSee('not estimated')
            ->assertDontSee('Fixture Operator')->assertSee('data-print-day', false);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame(5, substr_count($response->getContent(), 'data-print-day'));

        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($owner)->get(route('traveler.itineraries.print', [$trip, 999999]))->assertNotFound();
    }
}
