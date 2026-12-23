<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\User;
use App\Services\TravelHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\PlanningCatalogFixture;
use Tests\TestCase;

class TripLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const TABS = ['upcoming' => [], 'current' => ['tab' => 'current'], 'history' => ['tab' => 'history'],
        'drafts' => ['tab' => 'drafts'], 'archived' => ['tab' => 'archived']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 06:00:00');
    }

    private function trip(User $user, array $attributes = []): Trip
    {
        return $user->trips()->create($attributes + ['title' => 'Valley days', 'start_date' => '2026-12-20', 'end_date' => '2026-12-23',
            'status' => 'planned', 'timezone' => 'Asia/Kathmandu'])->refresh();
    }

    private function assertOnlyInTab(string $tab, Trip $trip): void
    {
        foreach (self::TABS as $key => $query) {
            $response = $this->get(route('traveler.trips.index', $query))->assertOk();
            $key === $tab ? $response->assertSee('data-trip-card="'.$trip->id.'"', false)
                : $response->assertDontSee('data-trip-card="'.$trip->id.'"', false);
        }
    }

    public function test_dates_alone_move_a_trip_from_upcoming_to_current_to_history_in_its_own_timezone(): void
    {
        $this->actingAs($user = User::factory()->create());
        $trip = $this->trip($user);

        // 23:59 on 19 December in Kathmandu.
        $this->travelTo('2026-12-19 18:14:00');
        $this->assertSame('upcoming', $trip->state());
        $this->assertOnlyInTab('upcoming', $trip);

        // One minute later it is the start date there, while it is still the 19th in UTC.
        $this->travelTo('2026-12-19 18:15:00');
        $this->assertSame('current', $trip->state());
        $this->assertOnlyInTab('current', $trip);

        // All of the end date stays current.
        $this->travelTo('2026-12-23 18:14:00');
        $this->assertSame('current', $trip->state());
        $this->assertOnlyInTab('current', $trip);

        $this->travelTo('2026-12-23 18:15:00');
        $this->assertSame('completed', $trip->state());
        $this->assertOnlyInTab('history', $trip);

        // Nothing had to run in between, and nothing was rewritten.
        $this->travelTo('2027-03-01');
        $this->assertOnlyInTab('history', $trip);
        $this->assertSame('planned', $trip->fresh()->status);
        $this->assertNull($trip->fresh()->archived_at);
    }

    public function test_a_created_trip_is_upcoming_unless_saved_as_a_draft_or_it_has_nowhere_to_go(): void
    {
        $destination = PlanningCatalogFixture::dataset()['destination'];
        $this->actingAs($user = User::factory()->create());
        $payload = ['title' => 'Winter break', 'description' => 'Temples and food', 'trip_type' => 'city', 'start_date' => '2026-12-20',
            'end_date' => '2026-12-22', 'timezone' => 'Asia/Kathmandu', 'traveler_count' => 1, 'budget_flexibility' => 'flexible',
            'route_type' => 'open', 'daily_start_time' => '08:00', 'daily_end_time' => '18:00', 'destination_ids' => [$destination->id]];
        $latest = fn () => $user->trips()->latest('id')->firstOrFail();

        $this->post(route('traveler.trips.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(['upcoming', 'Temples and food'], [$latest()->state(), $latest()->description]);

        $this->post(route('traveler.trips.store'), $payload + ['save_draft' => '1'])->assertSessionHasNoErrors();
        $draft = $latest();
        $this->assertSame('draft', $draft->state());

        // Finishing a draft moves it on.
        $this->put(route('traveler.trips.update', $draft), $payload + ['input_revision' => $draft->input_revision])->assertSessionHasNoErrors();
        $this->assertSame('upcoming', $draft->fresh()->state());

        $this->post(route('traveler.trips.store'), ['destination_ids' => []] + $payload)->assertSessionHasNoErrors();
        $this->assertSame('draft', $latest()->state());

        // The guided form's draft needs only its dates.
        $this->post(route('traveler.trips.store'), ['guided_create' => '1', 'save_draft' => '1', 'destination_ids' => [''],
            'start_date' => '2026-12-20', 'end_date' => '2026-12-22', 'daily_start_time' => '08:00', 'daily_end_time' => '18:00',
            'traveler_count' => 1, 'route_type' => 'open'])->assertSessionHasNoErrors();
        $this->assertSame(['draft', 'Untitled trip'], [$latest()->state(), $latest()->title]);

        // Past dates are allowed only while it stays a draft.
        $past = ['start_date' => '2026-11-01', 'end_date' => '2026-11-03'] + $payload;
        $this->post(route('traveler.trips.store'), $past)->assertSessionHasErrors('end_date');
        $this->post(route('traveler.trips.store'), $past + ['save_draft' => '1'])->assertSessionHasNoErrors();
    }

    public function test_editing_dates_moves_the_trip(): void
    {
        $destination = PlanningCatalogFixture::dataset()['destination'];
        $this->actingAs($user = User::factory()->create());
        $trip = $this->trip($user, ['destination_id' => $destination->id]);

        $this->put(route('traveler.trips.update', $trip), ['input_revision' => 1, 'title' => 'Valley days', 'trip_type' => 'city',
            'start_date' => '2026-12-01', 'end_date' => '2026-12-04', 'timezone' => 'Asia/Kathmandu', 'traveler_count' => 1,
            'budget_flexibility' => 'flexible', 'route_type' => 'open', 'daily_start_time' => '08:00', 'daily_end_time' => '18:00'])
            ->assertSessionHasNoErrors();
        $this->assertSame('current', $trip->fresh()->state());
    }

    public function test_marking_completed_is_only_for_current_trips_and_stays_completed(): void
    {
        $this->actingAs($user = User::factory()->create());
        $upcoming = $this->trip($user);
        $this->post(route('traveler.trips.complete', $upcoming), ['input_revision' => 1])->assertForbidden();

        $trip = $this->trip($user, ['start_date' => '2026-12-01', 'end_date' => '2026-12-09']);
        $this->post(route('traveler.trips.complete', $trip), ['input_revision' => 1])->assertRedirect(route('traveler.trips.index', ['tab' => 'history']));
        $this->assertSame('completed', $trip->fresh()->state());
        $this->assertSame('2026-12-09', $trip->fresh()->end_date->toDateString());
        $this->assertOnlyInTab('history', $trip);
        $this->get(route('traveler.trips.edit', $trip))->assertForbidden();
        $this->assertSame(1, app(TravelHistory::class)->for($user)['trips']);
    }

    public function test_archiving_is_manual_restorable_and_keeps_the_derived_state(): void
    {
        $this->actingAs($user = User::factory()->create());
        $trip = $this->trip($user);
        $this->post(route('traveler.trips.archive', $trip), ['input_revision' => 1])->assertSessionHasNoErrors();
        $this->assertOnlyInTab('archived', $trip);
        $this->get(route('traveler.trips.show', $trip))->assertOk();
        $this->get(route('traveler.expenses.show', $trip))->assertForbidden();

        // Restored after its dates passed, it belongs to history.
        $this->travelTo('2027-01-05');
        $this->assertOnlyInTab('archived', $trip);
        $this->post(route('traveler.trips.restore', $trip), ['input_revision' => 2])->assertRedirect(route('traveler.trips.show', $trip));
        $this->assertOnlyInTab('history', $trip);
    }

    public function test_deleting_soft_deletes_and_hides_the_trip_and_its_itinerary(): void
    {
        $this->actingAs($user = User::factory()->create());
        $trip = $this->trip($user, ['start_date' => '2026-11-01', 'end_date' => '2026-11-02']);
        $version = DB::table('itinerary_versions')->insertGetId(['trip_id' => $trip->id, 'version_number' => 1, 'status' => 'active',
            'version_reason' => 'initial', 'created_by_user_id' => $user->id]);

        $this->delete(route('traveler.trips.destroy', $trip), ['input_revision' => 1])->assertRedirect(route('traveler.trips.index'));
        $this->assertSoftDeleted($trip);
        $this->assertDatabaseHas('itinerary_versions', ['id' => $version]);
        foreach (self::TABS as $query) {
            $this->get(route('traveler.trips.index', $query))->assertDontSee('data-trip-card="'.$trip->id.'"', false);
        }
        $this->get(route('traveler.trips.show', $trip))->assertNotFound();
        $this->get(route('traveler.itineraries.show', [$trip, $version]))->assertNotFound();
    }

    public function test_duplicating_makes_a_draft_copy_and_leaves_the_original_alone(): void
    {
        $data = PlanningCatalogFixture::dataset();
        $this->actingAs($user = User::factory()->create());
        $trip = $this->trip($user, ['start_date' => '2026-11-01', 'end_date' => '2026-11-03', 'destination_id' => $data['destination']->id]);
        $trip->destinations()->attach($data['destination']->id, ['sequence' => 1]);
        $trip->attractions()->attach($data['places'][0]->id, ['preference_type' => 'preferred', 'is_selected' => true, 'stop_order' => 1, 'visit_date' => '2026-11-02']);
        DB::table('itinerary_versions')->insert(['trip_id' => $trip->id, 'version_number' => 1, 'status' => 'active', 'version_reason' => 'initial', 'created_by_user_id' => $user->id]);

        $this->post(route('traveler.trips.duplicate', $trip))->assertSessionHasNoErrors();
        $copy = $user->trips()->latest('id')->firstOrFail();
        $this->assertSame(['Copy of Valley days', 'draft'], [$copy->title, $copy->state()]);
        $this->assertSame([$data['destination']->id], $copy->destinations->modelKeys());
        $this->assertDatabaseHas('trip_attraction_preferences', ['trip_id' => $copy->id, 'attraction_id' => $data['places'][0]->id, 'stop_order' => 1, 'visit_date' => null]);
        $this->assertDatabaseMissing('itinerary_versions', ['trip_id' => $copy->id]);
        $this->assertDatabaseHas('trip_attraction_preferences', ['trip_id' => $trip->id, 'visit_date' => '2026-11-02']);
        $this->assertSame('completed', $trip->fresh()->state());
    }

    public function test_menus_offer_only_the_actions_of_each_state(): void
    {
        $this->actingAs($user = User::factory()->create());
        $this->trip($user);
        $upcoming = $this->get(route('traveler.trips.index'))->assertSee('Archive')->assertSee('Duplicate')->assertDontSee('Mark completed');
        $upcoming->assertSee('data-confirm-title="Delete this trip?"', false)->assertSee('“Valley days” will be removed', false);

        $this->travelTo('2026-12-21');
        $this->get(route('traveler.trips.index', ['tab' => 'current']))->assertSee('Edit remaining itinerary')->assertSee('Mark completed')
            ->assertSee('Day 2 of 4')->assertDontSee('>Duplicate<', false)->assertDontSee('>Archive<', false);

        $this->travelTo('2027-01-05');
        $this->get(route('traveler.trips.index', ['tab' => 'history']))->assertSee('>Duplicate<', false)
            ->assertDontSee('Mark completed')->assertDontSee('>Archive<', false)->assertDontSee('>Edit<', false);
    }

    public function test_each_tab_has_its_empty_state(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['upcoming' => 'No upcoming trips yet.', 'current' => "You don't have any ongoing trips.", 'history' => 'Your completed journeys will appear here.',
            'drafts' => "You don't have any unfinished itineraries.", 'archived' => 'No archived trips.'] as $tab => $message) {
            $this->get(route('traveler.trips.index', ['tab' => $tab]))->assertOk()->assertSee($message);
        }
    }

    public function test_another_traveller_cannot_see_or_act_on_a_trip(): void
    {
        $trip = $this->trip(User::factory()->create());
        $this->actingAs(User::factory()->create());
        $this->get(route('traveler.trips.index'))->assertDontSee('data-trip-card="'.$trip->id.'"', false);
        $this->get(route('traveler.trips.show', $trip))->assertForbidden();
        foreach (['archive', 'restore', 'complete', 'duplicate'] as $action) {
            $this->post(route('traveler.trips.'.$action, $trip), ['input_revision' => 1])->assertForbidden();
        }
        $this->delete(route('traveler.trips.destroy', $trip), ['input_revision' => 1])->assertForbidden();
        $this->assertNotSoftDeleted($trip);
    }

    public function test_the_migration_turns_old_archives_into_archived_and_finished_drafts_into_trips(): void
    {
        $destination = PlanningCatalogFixture::dataset()['destination'];
        $user = User::factory()->create();
        $planned = $this->trip($user, ['status' => 'draft', 'destination_id' => $destination->id]);
        $unfinished = $this->trip($user, ['status' => 'draft']);
        $archived = $this->trip($user, ['status' => 'draft', 'destination_id' => $destination->id]);
        $migration = require database_path('migrations/2026_12_23_000003_add_trip_lifecycle.php');
        $migration->down();
        DB::table('trips')->where('id', $archived->id)->update(['deleted_at' => now()]);
        $migration->up();

        $this->assertSame('upcoming', $planned->fresh()->state());
        $this->assertSame('draft', $unfinished->fresh()->state());
        $this->assertSame('archived', $archived->fresh()->state());
    }
}
