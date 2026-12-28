<?php

namespace Tests\Feature;

use App\Models\InterestTag;
use App\Models\GenerationRun;
use App\Models\TransportMode;
use App\Models\Trip;
use App\Models\User;
use App\Services\TripDraftService;
use Database\Seeders\RoadTransportModeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PlanningCatalogFixture;
use Tests\TestCase;

class TripDraftWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The fixed December dates below are still ahead.
        $this->travelTo('2026-12-01 12:00:00');
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'title' => 'My Kathmandu draft', 'trip_type' => 'city', 'start_date' => '2026-12-10', 'end_date' => '2026-12-12',
            'timezone' => 'Asia/Kathmandu', 'traveler_count' => 2, 'budget_amount' => '12000.50',
            'budget_flexibility' => 'strict', 'route_type' => 'open', 'daily_start_time' => '08:00', 'daily_end_time' => '18:00',
        ], $overrides);
    }

    private function draft(User $user): Trip
    {
        $this->actingAs($user)->post(route('traveler.trips.store'), $this->payload())->assertSessionHasNoErrors()->assertRedirect();

        return $user->trips()->latest('id')->firstOrFail();
    }

    private function choices(Trip $trip, array $rows, ?int $revision = null)
    {
        return $this->putJson(route('traveler.trips.stops', $trip), ['input_revision' => $revision ?? $trip->fresh()->input_revision, 'stops' => $rows]);
    }

    private function guidedPayload(array $catalog, array $overrides = []): array
    {
        $walk = TransportMode::where('mode_code', 'walking')->firstOrFail();
        $car = TransportMode::where('mode_code', 'private-car')->firstOrFail();

        return array_replace([
            'guided_create' => '1', 'destination_ids' => [$catalog['destination']->id],
            'start_location_text' => 'Selected hotel', 'start_latitude' => '27.7000000', 'start_longitude' => '85.3000000',
            'route_type' => 'open', 'end_location_text' => 'Airport', 'end_latitude' => '27.7100000', 'end_longitude' => '85.3200000',
            'start_date' => '2026-12-10', 'end_date' => '2026-12-12', 'daily_start_time' => '08:00', 'daily_end_time' => '18:00',
            'budget_amount' => '25000.00', 'traveler_count' => 2, 'traveler_type' => 'friends',
            'interest_tag_ids' => [$catalog['places'][0]->tags->first()->id],
            'transport_mode_ids' => [$walk->id, $car->id], 'primary_transport_mode_id' => $car->id,
            'rest_days_enabled' => '1', 'rest_days' => ['2026-12-11'],
        ], $overrides);
    }

    public function test_guided_form_persists_all_twelve_choices_and_reaches_generation(): void
    {
        $catalog = PlanningCatalogFixture::dataset();
        $this->seed(RoadTransportModeSeeder::class);
        $user = User::factory()->create(['preferred_currency' => 'USD']);
        $this->actingAs($user)->get(route('traveler.trips.create'))->assertOk()
            ->assertSee('Create your trip')->assertSee('name="guided_create"', false)
            ->assertSee('name="rest_days_enabled"', false)->assertSee('data-destination-search', false);

        $this->post(route('traveler.trips.store'), $this->guidedPayload($catalog))->assertSessionHasNoErrors()->assertRedirect();
        $trip = $user->trips()->sole();
        $this->assertSame('Fixture Planning City (synthetic) trip', $trip->title);
        $this->assertSame('NPR', $trip->budget_currency);
        $this->assertSame('friends', $trip->traveler_type);
        $this->assertSame(2, $trip->traveler_count);
        $this->assertSame(TransportMode::where('mode_code', 'private-car')->firstOrFail()->id, $trip->primary_transport_mode_id);
        $this->assertSame(2, $trip->transportModes()->count());
        $this->assertSame('Airport', $trip->end_location_text);
        $this->assertSame('08:00', substr($trip->daily_start_time, 0, 5));
        $this->assertDatabaseHas('trip_day_availabilities', ['trip_id' => $trip->id, 'date' => '2026-12-11', 'is_rest_day' => true]);
        $this->assertDatabaseHas('trip_interests', ['trip_id' => $trip->id, 'tag_id' => $catalog['places'][0]->tags->first()->id]);
        $this->get(route('traveler.trips.show', $trip))->assertOk()->assertSee('Generate itinerary');
        $this->get(route('traveler.trips.edit', $trip))->assertOk()
            ->assertSee('name="primary_transport_mode_id"', false);

        Queue::fake();
        $this->post(route('traveler.itineraries.store', $trip), [
            'input_revision' => $trip->input_revision, 'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('generation_runs', ['trip_id' => $trip->id, 'status' => 'queued']);
        $snapshot = GenerationRun::where('trip_id', $trip->id)->firstOrFail()->input_snapshot;
        $this->assertSame($trip->primary_transport_mode_id, $snapshot['mode']['id']);
        $this->assertTrue($snapshot['days']['2026-12-11']['rest']);
    }

    public function test_guided_form_validates_required_choices_dates_locations_and_rest_days(): void
    {
        $catalog = PlanningCatalogFixture::dataset();
        $this->seed(RoadTransportModeSeeder::class);
        $this->actingAs(User::factory()->create());
        $base = $this->guidedPayload($catalog);
        foreach ([
            [['destination_ids' => ['']], 'destination_ids.0'],
            [['destination_ids' => [['invalid']]], 'destination_ids.0'],
            [['start_latitude' => null], 'start_latitude'],
            [['end_date' => '2026-12-09'], 'end_date'],
            [['daily_end_time' => '07:00'], 'daily_end_time'],
            [['budget_amount' => null], 'budget_amount'],
            [['traveler_count' => 0], 'traveler_count'],
            [['traveler_type' => 'solo'], 'traveler_count'],
            [['interest_tag_ids' => []], 'interests'],
            [['transport_mode_ids' => []], 'transport_mode_ids'],
            [['primary_transport_mode_id' => 999999], 'primary_transport_mode_id'],
            [['rest_days' => ['2026-12-13']], 'rest_days.0'],
            [['rest_days' => []], 'rest_days'],
            [['rest_days' => ['2026-12-10', '2026-12-11', '2026-12-12']], 'rest_days'],
        ] as [$changes, $field]) {
            $this->postJson(route('traveler.trips.store'), array_replace($base, $changes))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertDatabaseCount('trips', 0);
    }

    public function test_guided_return_to_start_clears_optional_end_location_and_rest_dates_can_be_disabled(): void
    {
        $catalog = PlanningCatalogFixture::dataset();
        $this->seed(RoadTransportModeSeeder::class);
        $user = User::factory()->create();
        $payload = $this->guidedPayload($catalog, ['route_type' => 'return_to_start', 'rest_days_enabled' => '0']);
        $this->actingAs($user)->post(route('traveler.trips.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $trip = $user->trips()->sole();
        $this->assertNull($trip->end_location_text);
        $this->assertNull($trip->end_latitude);
        $this->assertSame(0, $trip->transportModes()->where('mode_code', 'hired-car')->count());
        $this->assertDatabaseCount('trip_day_availabilities', 0);
    }

    public function test_editing_a_guided_trip_keeps_alternative_modes_and_can_change_the_planning_mode(): void
    {
        $catalog = PlanningCatalogFixture::dataset();
        $this->seed(RoadTransportModeSeeder::class);
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('traveler.trips.store'), $this->guidedPayload($catalog))->assertSessionHasNoErrors();
        $trip = $user->trips()->sole();
        $walking = TransportMode::where('mode_code', 'walking')->firstOrFail();
        $car = TransportMode::where('mode_code', 'private-car')->firstOrFail();
        $this->put(route('traveler.trips.update', $trip), $this->payload([
            'input_revision' => $trip->input_revision, 'transport_mode_ids' => [$walking->id, $car->id],
            'primary_transport_mode_id' => $walking->id, 'traveler_type' => 'family',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($walking->id, $trip->fresh()->primary_transport_mode_id);
        $this->assertSame(2, $trip->fresh()->transportModes()->count());
        $this->assertSame('family', $trip->fresh()->traveler_type);
        $this->assertDatabaseHas('trip_day_availabilities', ['trip_id' => $trip->id, 'date' => '2026-12-11', 'is_rest_day' => true]);
    }

    public function test_simple_trip_form_keeps_unresolved_drafts_and_explains_generation_setup(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('traveler.trips.create'))->assertOk()
            ->assertSee('Create your trip')->assertSee('Search Kathmandu, Pokhara')->assertSee('Create trip')
            ->assertSee('name="destination_ids[]"', false)->assertSee('data-location-latitude', false);

        $this->post(route('traveler.trips.store'), $this->payload(['start_location_text' => 'Kathmandu',
            'transport_mode_ids_present' => '1', 'transport_mode_ids' => ['']]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $trip = $user->trips()->latest('id')->firstOrFail();
        $this->assertSame(0, $trip->transportModes()->count());
        $this->get(route('traveler.trips.show', $trip))->assertOk()
            ->assertSee('Search and select a starting location.')
            ->assertSee('Choose a destination.');
    }

    public function test_completed_trip_setup_exposes_generation_without_claiming_catalog_feasibility(): void
    {
        $catalog = PlanningCatalogFixture::dataset();
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('traveler.trips.store'), $this->payload([
            'destination_ids' => [$catalog['destination']->id],
            'transport_mode_ids_present' => '1', 'transport_mode_ids' => [$catalog['mode']->id],
            'start_location_text' => 'Selected hotel', 'start_latitude' => '27.7172453', 'start_longitude' => '85.3239605',
        ]))->assertSessionHasNoErrors();

        $trip = $user->trips()->latest('id')->firstOrFail();
        $this->get(route('traveler.trips.show', $trip))->assertOk()
            ->assertSee('Trip setup is complete.')
            ->assertSee('Generate itinerary')
            ->assertSee('Saved choices · not scheduled')->assertSee('Saved choices map')
            ->assertSee('&quot;kind&quot;:&quot;choices&quot;', false)
            ->assertDontSee('27.7172453');
    }

    public function test_account_defaults_are_copied_and_later_account_changes_do_not_change_the_trip(): void
    {
        $data = PlanningCatalogFixture::dataset();
        $user = User::factory()->create(['preferred_currency' => 'USD']);
        $user->preferences()->create(['default_travel_pace' => 'relaxed', 'indoor_outdoor_preference' => 'outdoor', 'default_transport_mode_id' => $data['mode']->id]);
        $tag = $data['places'][0]->tags->first();
        $user->defaultInterests()->attach($tag->id, ['weight' => '0.6250']);
        $trip = $this->draft($user);
        $this->assertSame('USD', $trip->budget_currency);
        $this->assertSame('relaxed', $trip->travel_pace);
        $this->assertEquals(1.0, $trip->interests->first()->pivot->importance_weight);
        $this->assertSame([$data['mode']->id], $trip->transportModes->modelKeys());
        $this->assertDatabaseHas('trip_preferences', ['trip_id' => $trip->id, 'indoor_outdoor_preference' => 'outdoor']);
        $user->update(['preferred_currency' => 'NPR']);
        $user->preferences()->update(['default_travel_pace' => 'packed', 'indoor_outdoor_preference' => 'indoor', 'default_transport_mode_id' => null]);
        $user->defaultInterests()->detach();
        $this->get(route('traveler.trips.show', $trip))->assertOk()->assertSee('USD 12000.50')->assertSee('Relaxed pace');
        $this->get(route('traveler.trips.edit', $trip))->assertOk();
        $this->assertSame(1, $trip->fresh()->input_revision);
        $this->assertSame(1, $trip->fresh()->interests()->count());
        $this->assertSame(1, $trip->fresh()->transportModes()->count());
    }

    public function test_old_weights_reach_new_and_edited_trips_as_equal_selected_interests(): void
    {
        $data = PlanningCatalogFixture::dataset();
        $user = User::factory()->create();
        $first = $data['places'][0]->tags->first();
        $second = InterestTag::create(['name' => 'Second', 'slug' => 'second', 'is_active' => true]);
        $zero = InterestTag::create(['name' => 'Zero', 'slug' => 'zero', 'is_active' => true]);
        $user->defaultInterests()->attach([$first->id => ['weight' => '0.4000'], $second->id => ['weight' => '0.7000'], $zero->id => ['weight' => '0']]);
        $weights = fn ($trip) => $trip->interests()->orderBy('interest_tags.id')->get()->mapWithKeys(fn ($tag) => [$tag->id => (float) $tag->pivot->importance_weight])->all();

        $trip = $this->draft($user);
        $this->assertSame([$first->id => 1.0, $second->id => 1.0], $weights($trip));
        $this->get(route('traveler.trips.edit', $trip))->assertOk()->assertSee('name="interest_tag_ids[]"', false)->assertDontSee('[weight]', false);

        $this->put(route('traveler.trips.update', $trip), $this->payload(['input_revision' => 1, 'interests_present' => '1', 'interest_tag_ids' => [(string) $second->id]]))
            ->assertSessionHasNoErrors();
        $this->assertSame([$second->id => 1.0], $weights($trip));

        $this->put(route('traveler.trips.update', $trip), $this->payload(['input_revision' => 2, 'interests_present' => '1']))->assertSessionHasNoErrors();
        $this->assertSame([], $weights($trip));
    }

    public function test_settings_destinations_windows_endpoints_and_weighted_choices_round_trip(): void
    {
        $data = PlanningCatalogFixture::dataset();
        $user = User::factory()->create();
        $trip = $this->draft($user);
        $payload = $this->payload(['input_revision' => 1, 'destination_ids' => [$data['destination']->id], 'transport_mode_ids' => [$data['mode']->id],
            'interests' => [['tag_id' => $data['places'][0]->tags->first()->id, 'weight' => '0.75']],
            'start_location_text' => 'Hotel', 'start_latitude' => '27.7172453', 'start_longitude' => '85.3239605',
            'end_location_text' => 'Airport', 'end_latitude' => '27.7000000', 'end_longitude' => '85.3000000',
            'days' => [['date' => '2026-12-11', 'starts_at' => '10:00', 'ends_at' => '16:30', 'is_rest_day' => false]]]);
        $this->put(route('traveler.trips.update', $trip), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $trip->refresh();
        $this->assertSame(2, $trip->input_revision);
        $this->assertSame('27.7172453', $trip->start_latitude);
        $this->assertSame([$data['destination']->id], $trip->destinations->modelKeys());
        $this->assertDatabaseHas('trip_day_availabilities', ['trip_id' => $trip->id, 'date' => '2026-12-11']);
        $this->get(route('traveler.trips.show', $trip))->assertOk()->assertSee('Airport')->assertSee('2026-12-11');
        $this->put(route('traveler.trips.update', $trip), array_replace($payload, ['input_revision' => 2]))->assertSessionHasNoErrors();
        $this->assertSame(2, $trip->fresh()->input_revision, 'An unchanged save must not change revision.');
        $payload = $this->payload(['input_revision' => 2, 'route_type' => 'return_to_start',
            'start_latitude' => '27.7', 'start_longitude' => '85.3',
            'end_location_text' => 'Airport', 'end_latitude' => '27.7000000', 'end_longitude' => '85.3000000']);
        $this->put(route('traveler.trips.update', $trip), $payload)->assertSessionHasNoErrors();
        $trip->refresh();
        $this->assertNull($trip->end_location_text);
        $this->assertNull($trip->end_latitude);
        $this->assertNull($trip->end_longitude);
        $this->get(route('traveler.trips.show', $trip))->assertSee('Same as start');
        $this->get(route('traveler.trips.edit', $trip))->assertSee('The trip ends at its starting location.')->assertSee('data-trip-location="end"', false)->assertSee('hidden disabled', false);
    }

    public function test_stops_priorities_and_order_persist_after_reloading_explore_and_no_op_is_stable(): void
    {
        $data = PlanningCatalogFixture::dataset();
        $trip = $this->draft(User::factory()->create());
        [$a,$b,$c] = $data['places']->all();
        $rows = [['attraction_id' => $b->id, 'preference_type' => 'must_visit', 'is_selected' => true], ['attraction_id' => $a->id, 'preference_type' => 'preferred', 'is_selected' => true], ['attraction_id' => $c->id, 'preference_type' => 'excluded', 'is_selected' => false]];
        $this->choices($trip, $rows)->assertOk()->assertJsonPath('input_revision', 2);
        $this->getJson(route('traveler.trips.show', $trip))->assertOk()->assertJsonCount(3, 'stops');
        $this->get(route('geographic.explore', ['trip_id' => $trip->id, 'catalog' => 'attractions']))->assertOk()->assertViewHas('tripSelection', fn ($selection) => $selection['input_revision'] === 2 && collect($selection['stops'])->firstWhere('attraction_id', $b->id)['stop_order'] === 1);
        $this->choices($trip, $rows)->assertOk()->assertJsonPath('input_revision', 2);
        [$rows[0],$rows[1]] = [$rows[1], $rows[0]];
        $this->choices($trip, $rows)->assertOk()->assertJsonPath('input_revision', 3);
        $this->assertDatabaseHas('trip_attraction_preferences', ['trip_id' => $trip->id, 'attraction_id' => $a->id, 'stop_order' => 1]);
        $this->choices($trip, [$rows[0], $rows[2]])->assertOk();
        $this->assertDatabaseMissing('trip_attraction_preferences', ['trip_id' => $trip->id, 'attraction_id' => $b->id]);
    }

    public function test_explore_day_assignments_persist_and_reject_dates_outside_the_trip(): void
    {
        $data = PlanningCatalogFixture::dataset();
        $trip = $this->draft(User::factory()->create());
        [$a, $b] = $data['places']->all();
        $rows = [
            ['attraction_id' => $a->id, 'preference_type' => 'preferred', 'is_selected' => true, 'visit_date' => '2026-12-10'],
            ['attraction_id' => $b->id, 'preference_type' => 'preferred', 'is_selected' => true, 'visit_date' => '2026-12-11'],
        ];

        $this->choices($trip, $rows)->assertOk()->assertJsonPath('stops.1.visit_date', '2026-12-11');
        $this->get(route('geographic.explore', ['trip_id' => $trip->id, 'catalog' => 'attractions']))
            ->assertOk()->assertSee('data-day-tabs', false)->assertDontSee('data-day-slider', false)
            ->assertViewHas('tripSelection', fn ($selection) => $selection['stops'][1]['visit_date'] === '2026-12-11');
        $rows[0]['visit_date'] = '2026-12-12';
        $this->choices($trip, $rows)->assertOk();
        $this->assertDatabaseHas('trip_attraction_preferences', ['trip_id' => $trip->id, 'attraction_id' => $a->id, 'visit_date' => '2026-12-12']);
        $rows[0]['visit_date'] = '2026-12-13';
        $this->choices($trip, $rows)->assertUnprocessable()->assertJsonValidationErrors('stops.0.visit_date');
        $this->assertDatabaseHas('trip_attraction_preferences', ['trip_id' => $trip->id, 'attraction_id' => $a->id, 'visit_date' => '2026-12-12']);
    }

    public function test_sources_duplicates_contradictions_and_unavailable_new_attractions_are_rejected(): void
    {
        $a = PlanningCatalogFixture::attraction();
        $trip = $this->draft(User::factory()->create());
        $row = ['attraction_id' => $a->id, 'preference_type' => 'preferred', 'is_selected' => true];
        $this->choices($trip, [$row, $row])->assertUnprocessable()->assertJsonValidationErrors('stops.0.attraction_id');
        $this->choices($trip, [array_replace($row, ['preference_type' => 'excluded'])])->assertUnprocessable();
        $this->choices($trip, [array_replace($row, ['preference_type' => 'must_visit', 'is_selected' => false])])->assertUnprocessable();
        $this->choices($trip, [['source_place_id' => $a->id, 'preference_type' => 'preferred', 'is_selected' => true]])->assertUnprocessable();
        $a->update(['is_active' => false]);
        $this->choices($trip, [$row])->assertUnprocessable();
        $this->assertSame(1, $trip->fresh()->input_revision);
    }

    public function test_incomplete_attractions_retain_readiness_warnings_and_can_be_removed_after_deactivation(): void
    {
        $a = PlanningCatalogFixture::attraction();
        $a->update(['verification_status' => 'needs_review', 'estimated_visit_minutes' => null]);
        $trip = $this->draft(User::factory()->create());
        $row = ['attraction_id' => $a->id, 'preference_type' => 'preferred', 'is_selected' => true];
        $this->choices($trip, [$row])->assertOk()->assertJsonPath('stops.0.readiness.ready', false);
        $this->get(route('traveler.trips.show', $trip))->assertOk()->assertSee('Some details are missing.')->assertDontSee('administrator review');
        $a->update(['is_active' => false]);
        $this->choices($trip, [])->assertOk()->assertJsonCount(0, 'stops');
    }

    public function test_every_trip_endpoint_rejects_other_users_and_forged_owner_fields(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $trip = $this->draft($owner);
        $this->actingAs($other);
        foreach (['show', 'edit'] as $action) {
            $this->get(route('traveler.trips.'.$action, $trip))->assertForbidden();
        }
        $this->get(route('geographic.explore', ['trip_id' => $trip->id]))->assertForbidden();
        $this->put(route('traveler.trips.update', $trip), $this->payload(['input_revision' => 1]))->assertForbidden();
        $this->choices($trip, [])->assertForbidden();
        $this->delete(route('traveler.trips.destroy', $trip), ['input_revision' => 1])->assertForbidden();
        $this->post(route('traveler.trips.restore', $trip), ['input_revision' => 1])->assertForbidden();
        $this->get(route('traveler.trips.index'))->assertOk()->assertDontSee($trip->title);
        $this->postJson(route('traveler.trips.store'), $this->payload(['user_id' => $owner->id]))->assertUnprocessable();
        $this->actingAs($owner)->putJson(route('traveler.trips.update', $trip), $this->payload(['input_revision' => 1, 'user_id' => $other->id]))->assertUnprocessable();
        $this->assertSame($owner->id, $trip->fresh()->user_id);
    }

    public function test_stale_settings_stop_archive_and_restore_edits_return_409_without_overwriting(): void
    {
        $trip = $this->draft(User::factory()->create());
        $opened = TripDraftService::detailsToken($trip->fresh());
        // The first save changes planning settings, so every other open form is stale.
        $this->put(route('traveler.trips.update', $trip), $this->payload(['input_revision' => 1, 'title' => 'Current title',
            'traveler_count' => 3, 'details_token' => $opened]))->assertSessionHasNoErrors();
        $this->putJson(route('traveler.trips.update', $trip), $this->payload(['input_revision' => 1, 'title' => 'Stale title']))->assertConflict();
        // A tab with the current revision but the old name cannot undo a rename either.
        $this->putJson(route('traveler.trips.update', $trip), $this->payload(['input_revision' => 2, 'title' => 'Stale title',
            'traveler_count' => 3, 'details_token' => $opened]))->assertConflict();
        $this->choices($trip, [], 1)->assertConflict();
        $this->deleteJson(route('traveler.trips.destroy', $trip), ['input_revision' => 1])->assertConflict();
        $this->assertSame('Current title', $trip->fresh()->title);
        $trip->forceFill(['status' => 'planned'])->save();
        $this->post(route('traveler.trips.archive', $trip), ['input_revision' => 2])->assertRedirect();
        $this->postJson(route('traveler.trips.restore', $trip), ['input_revision' => 1])->assertConflict();
    }

    public function test_archive_and_restore_preserve_trip_settings_and_stops_without_hard_deletion(): void
    {
        $a = PlanningCatalogFixture::attraction();
        $owner = User::factory()->create();
        $trip = $this->draft($owner);
        $this->choices($trip, [['attraction_id' => $a->id, 'preference_type' => 'preferred', 'is_selected' => true]])->assertOk();
        $trip->forceFill(['status' => 'planned'])->save();
        $this->post(route('traveler.trips.archive', $trip), ['input_revision' => 2])->assertRedirect(route('traveler.trips.index', ['tab' => 'archived']));
        $this->assertNotSoftDeleted($trip);
        $this->assertNotNull($trip->fresh()->archived_at);
        $this->assertDatabaseHas('trip_attraction_preferences', ['trip_id' => $trip->id, 'attraction_id' => $a->id]);
        $this->get(route('traveler.trips.show', $trip))->assertOk()->assertSee('Restore');
        $this->get(route('geographic.explore', ['trip_id' => $trip->id]))->assertForbidden();
        $this->get(route('traveler.trips.edit', $trip))->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('traveler.trips.restore', $trip), ['input_revision' => 2])->assertForbidden();
        $this->actingAs($owner)->post(route('traveler.trips.restore', $trip), ['input_revision' => 2])->assertRedirect(route('traveler.trips.show', $trip));
        $this->assertNull($trip->fresh()->archived_at);
        $this->assertSame(2, $trip->fresh()->input_revision, 'Archiving and restoring change no planning input.');
    }

    public function test_auth_role_and_non_draft_mutation_boundaries(): void
    {
        $this->get(route('traveler.trips.index'))->assertRedirect(route('login'));
        $trip = $this->draft(User::factory()->create());
        $trip->update(['status' => 'completed']);
        $this->get(route('traveler.trips.show', $trip))->assertOk();
        $this->put(route('traveler.trips.update', $trip), $this->payload(['input_revision' => 1]))->assertForbidden();
        $this->post(route('traveler.trips.archive', $trip), ['input_revision' => 1])->assertForbidden();
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $this->actingAs($admin)->get(route('traveler.trips.index'))->assertForbidden();
        $inactive = User::factory()->create();
        $inactive->forceFill(['is_active' => false])->save();
        $this->actingAs($inactive)->post(route('traveler.trips.store'), $this->payload())->assertForbidden();
    }

    public function test_html_can_clear_all_choices_and_rendered_titles_are_escaped(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $trip = $this->draft(User::factory()->create());
        $this->choices($trip, [['attraction_id' => $place->id, 'preference_type' => 'preferred', 'is_selected' => true]])->assertOk();
        $this->put(route('traveler.trips.stops', $trip), ['input_revision' => 2, 'stops_present' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(0, $trip->attractions()->count());
        $this->put(route('traveler.trips.update', $trip), $this->payload(['input_revision' => 3, 'title' => '<script>alert(1)</script>']))->assertSessionHasNoErrors();
        $this->get(route('traveler.trips.show', $trip))->assertOk()->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_inactive_and_unsupported_references_and_duplicate_daily_windows_are_rejected(): void
    {
        $data = PlanningCatalogFixture::dataset();
        $user = User::factory()->create();
        $trip = $this->draft($user);
        $tag = $data['places'][0]->tags->first();
        $tag->update(['is_active' => false]);
        $data['mode']->update(['routing_profile' => null]);
        $day = ['date' => '2026-12-11', 'starts_at' => '10:00', 'ends_at' => '16:00', 'is_rest_day' => false];
        $this->putJson(route('traveler.trips.update', $trip), $this->payload(['input_revision' => 1, 'interests' => [['tag_id' => $tag->id, 'weight' => '0.5']], 'transport_mode_ids' => [$data['mode']->id], 'days' => [$day, $day], 'destination_ids' => [$data['destination']->id, $data['destination']->id]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['interests.0.tag_id', 'transport_mode_ids.0', 'days.0.date', 'destination_ids.0']);
        $this->assertSame(1, $trip->fresh()->input_revision);
    }

    public function test_an_existing_inactive_preference_cannot_be_newly_selected(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $trip = $this->draft(User::factory()->create());
        $row = ['attraction_id' => $place->id, 'preference_type' => 'preferred', 'is_selected' => false];
        $this->choices($trip, [$row])->assertOk();
        $place->update(['is_active' => false]);
        $this->choices($trip, [array_replace($row, ['is_selected' => true])])->assertUnprocessable();
        $this->choices($trip, [$row])->assertOk()->assertJsonPath('input_revision', 2);
        $this->choices($trip, [])->assertOk();
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_draft_inputs_are_rejected_without_creating_trips(array $input, string $field): void
    {
        $this->actingAs(User::factory()->create())->postJson(route('traveler.trips.store'), $this->payload($input))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('trips', 0);
    }

    public static function invalidInputs(): array
    {
        return [
            'reversed dates' => [['end_date' => '2026-12-01'], 'end_date'], 'bad date' => [['start_date' => 'not-a-date'], 'start_date'],
            'too long' => [['end_date' => '2027-12-10'], 'end_date'], 'negative budget' => [['budget_amount' => '-1'], 'budget_amount'],
            'too precise' => [['budget_amount' => '1.001'], 'budget_amount'], 'overflow' => [['budget_amount' => '10000000000'], 'budget_amount'],
            'currency' => [['budget_currency' => 'XYZ'], 'budget_currency'], 'timezone' => [['timezone' => 'Moon/Base'], 'timezone'],
            'party' => [['traveler_count' => 0], 'traveler_count'], 'latitude' => [['start_latitude' => '91', 'start_longitude' => '85'], 'start_latitude'],
            'longitude' => [['end_latitude' => '27', 'end_longitude' => '181'], 'end_longitude'], 'half pair' => [['start_latitude' => '27'], 'start_longitude'],
            'daily window' => [['daily_end_time' => '07:00'], 'daily_end_time'], 'forged revision' => [['input_revision' => 80], 'input_revision'],
            'day outside' => [['days' => [['date' => '2026-12-20', 'starts_at' => '08:00', 'ends_at' => '12:00', 'is_rest_day' => false]]], 'days.0.date'],
            'bad day window' => [['days' => [['date' => '2026-12-11', 'starts_at' => '18:00', 'ends_at' => '12:00', 'is_rest_day' => false]]], 'days.0.ends_at'],
        ];
    }
}
