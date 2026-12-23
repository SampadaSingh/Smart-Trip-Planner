<?php

namespace Tests\Feature;

use App\Models\GenerationRun;
use App\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ItineraryFixture;
use Tests\TestCase;

class ItineraryCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_follows_the_current_places(): void
    {
        $catalog = ItineraryFixture::catalog();
        [$first, $second] = $catalog['places'];
        $owner = ItineraryFixture::traveler();
        $trip = Trip::forceCreate(['user_id' => $owner->id, 'title' => 'Valley days', 'start_date' => '2030-03-04',
            'end_date' => '2030-03-04', 'timezone' => 'Asia/Kathmandu', 'budget_currency' => 'NPR']);
        $trip->attractions()->attach($first->id, ['preference_type' => 'preferred', 'is_selected' => true, 'stop_order' => 1]);
        $version = function (int $number, string $status, array $names) use ($trip, $owner): int {
            $id = DB::table('itinerary_versions')->insertGetId(['trip_id' => $trip->id, 'version_number' => $number, 'status' => $status,
                'version_reason' => 'initial', 'created_by_user_id' => $owner->id]);
            $day = DB::table('itinerary_days')->insertGetId(['itinerary_version_id' => $id, 'day_number' => 1, 'itinerary_date' => '2030-03-04']);
            foreach ($names as $order => [$place, $name, $state]) {
                DB::table('itinerary_stops')->insert(['itinerary_day_id' => $day, 'attraction_id' => $place, 'stop_order' => $order + 1,
                    'stop_type' => 'attraction', 'title_override' => $name, 'status' => $state]);
            }

            return $id;
        };
        $active = $version(1, 'active', [[$first->id, 'Kept place', 'completed'], [$second->id, 'Dropped in editor', 'planned']]);
        $url = route('traveler.itineraries.calendar', [$trip, $active]);
        $this->actingAs($owner)->get($url)->assertSee('Dropped in editor')->assertDontSee('not activated yet');

        // Removing a visit in the editor saves a newer plan; the calendar shows it and keeps what was done.
        $newer = $version(2, 'draft', [[$first->id, 'Kept place', 'planned']]);
        $this->get($url)->assertSee('Kept place')->assertSeeText('Done')->assertDontSee('Dropped in editor')->assertSee('not activated yet');

        // Removing a picked place from the trip's list takes it off too.
        GenerationRun::forceCreate(['trip_id' => $trip->id, 'requested_by_user_id' => $owner->id, 'result_version_id' => $newer,
            'idempotency_key' => (string) Str::uuid(), 'input_revision' => 1, 'status' => 'completed', 'snapshot_hash' => str_repeat('a', 64), 'algorithm_version' => 'test',
            'input_snapshot' => ['attractions' => ['place-'.$first->id => ['id' => $first->id, 'chosen' => true]]]]);
        $this->get($url)->assertSee('Kept place');
        $trip->attractions()->detach($first->id);
        $this->get($url)->assertDontSee('Kept place')->assertSee('No visits on this day.');
    }

    public function test_the_owner_sees_each_trip_day_with_its_visits_and_status(): void
    {
        $owner = ItineraryFixture::traveler();
        $trip = Trip::forceCreate(['user_id' => $owner->id, 'title' => 'Valley days', 'start_date' => '2030-03-04',
            'end_date' => '2030-03-05', 'timezone' => 'Asia/Kathmandu', 'budget_currency' => 'NPR']);
        $version = DB::table('itinerary_versions')->insertGetId(['trip_id' => $trip->id, 'version_number' => 1, 'status' => 'active',
            'version_reason' => 'initial', 'created_by_user_id' => $owner->id]);
        foreach (['2030-03-04' => ['First stupa', 'completed'], '2030-03-05' => ['Second museum', 'skipped']] as $date => [$name, $status]) {
            $day = DB::table('itinerary_days')->insertGetId(['itinerary_version_id' => $version, 'day_number' => (int) substr($date, -1), 'itinerary_date' => $date]);
            DB::table('itinerary_stops')->insert(['itinerary_day_id' => $day, 'stop_order' => 1, 'stop_type' => 'attraction', 'title_override' => $name, 'status' => $status]);
        }
        $url = route('traveler.itineraries.calendar', [$trip, $version]);

        $this->actingAs($owner)->get($url)->assertOk()->assertSee('Monday, March 4')->assertSee('First stupa')
            ->assertSee('Second museum')->assertSeeText('Done')->assertDontSeeText('Skipped');
        $this->get($url.'?date=2030-03-05')->assertSee('Tuesday, March 5')->assertSeeText('Skipped');
        $this->get($url.'?date=not-a-date')->assertOk()->assertSee('Monday, March 4');
        $this->actingAs(ItineraryFixture::traveler())->get($url)->assertForbidden();
    }
}
