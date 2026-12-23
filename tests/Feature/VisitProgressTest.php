<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\User;
use App\Services\TravelHistory;
use App\Services\VisitProgress;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ItineraryFixture;
use Tests\TestCase;

class VisitProgressTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Trip $trip;

    private array $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-10 05:00:00');
        $this->catalog = ItineraryFixture::catalog();
        $this->owner = ItineraryFixture::traveler();
        $this->trip = Trip::forceCreate(['user_id' => $this->owner->id, 'title' => 'Valley days', 'start_date' => '2026-12-10',
            'end_date' => '2026-12-11', 'timezone' => 'Asia/Kathmandu', 'budget_currency' => 'NPR']);
    }

    /** @return array{0: int, 1: int} version and stop ids */
    private function itinerary(string $status = 'active', string $date = '2026-12-10', int $number = 1): array
    {
        $version = DB::table('itinerary_versions')->insertGetId(['trip_id' => $this->trip->id, 'version_number' => $number, 'status' => $status,
            'version_reason' => 'initial', 'created_by_user_id' => $this->owner->id]);
        $day = DB::table('itinerary_days')->insertGetId(['itinerary_version_id' => $version, 'day_number' => 1, 'itinerary_date' => $date]);
        $stop = DB::table('itinerary_stops')->insertGetId(['itinerary_day_id' => $day, 'attraction_id' => $this->catalog['places'][0]->id,
            'stop_order' => 1, 'stop_type' => 'attraction']);

        return [$version, $stop];
    }

    private function mark(int $version, int $stop, array $data)
    {
        return $this->actingAs($this->owner)->post(route('traveler.itineraries.progress', [$this->trip, $version, $stop]), $data);
    }

    public function test_a_visit_is_started_finished_counted_in_history_and_can_be_undone(): void
    {
        [$version, $stop] = $this->itinerary();

        $this->mark($version, $stop, ['status' => 'in_progress'])->assertRedirect();
        CarbonImmutable::setTestNow('2026-12-10 06:30:00');
        $this->mark($version, $stop, ['status' => 'completed'])->assertRedirect();

        $this->assertSame('completed', DB::table('itinerary_stops')->value('status'));
        $this->assertSame(90, (int) DB::table('visit_records')->sole()->actual_duration_minutes);
        $this->assertSame([$this->catalog['places'][0]->id], app(TravelHistory::class)->for($this->owner)['visited']);

        $this->mark($version, $stop, ['status' => 'planned'])->assertRedirect();
        $this->assertSame(0, DB::table('visit_records')->count());
        $this->assertSame([], app(TravelHistory::class)->for($this->owner)['visited']);
    }

    public function test_typed_times_are_saved_and_must_be_in_order(): void
    {
        [$version, $stop] = $this->itinerary();

        $this->mark($version, $stop, ['status' => 'completed', 'actual_start' => '11:00', 'actual_end' => '10:00'])->assertSessionHasErrors('actual_end');
        $this->mark($version, $stop, ['status' => 'completed', 'actual_start' => '09:00', 'actual_end' => '10:15'])->assertSessionHasNoErrors();

        $this->assertSame(75, (int) DB::table('visit_records')->sole()->actual_duration_minutes);
    }

    public function test_a_later_day_can_be_skipped_but_not_marked_done(): void
    {
        [$version, $stop] = $this->itinerary(date: '2026-12-11');

        $this->mark($version, $stop, ['status' => 'completed'])->assertSessionHasErrors('status');
        $this->mark($version, $stop, ['status' => 'skipped'])->assertSessionHasNoErrors();
        $this->assertSame('skipped', DB::table('itinerary_stops')->value('status'));
    }

    public function test_only_the_owner_of_the_active_itinerary_records_visits(): void
    {
        [$version, $stop] = $this->itinerary('draft');
        $this->mark($version, $stop, ['status' => 'completed'])->assertConflict();

        DB::table('itinerary_versions')->update(['status' => 'active']);
        $this->owner = ItineraryFixture::traveler();
        $this->mark($version, $stop, ['status' => 'completed'])->assertForbidden();
        $this->assertSame(0, DB::table('visit_records')->count());
    }

    public function test_progress_moves_to_the_version_that_replaces_the_active_one(): void
    {
        [$old, $stop] = $this->itinerary();
        $this->mark($old, $stop, ['status' => 'completed']);
        [$new, $newStop] = $this->itinerary('draft', number: 2);

        app(VisitProgress::class)->carryOver($old, $new);

        $this->assertSame('completed', DB::table('itinerary_stops')->where('id', $newStop)->value('status'));
        $this->assertSame($newStop, (int) DB::table('visit_records')->sole()->itinerary_stop_id);
    }

    public function test_a_duplicate_copies_settings_and_places_but_not_itineraries(): void
    {
        $this->itinerary();
        $this->trip->attractions()->attach($this->catalog['places'][0]->id, ['preference_type' => 'must_visit', 'is_selected' => true, 'stop_order' => 1]);
        $this->trip->destinations()->attach($this->catalog['destination']->id, ['sequence' => 1]);

        $this->actingAs($this->owner)->post(route('traveler.trips.duplicate', $this->trip))->assertRedirect();

        $copy = Trip::whereKeyNot($this->trip->id)->sole();
        $this->assertSame('Copy of Valley days', $copy->title);
        $this->assertSame('draft', $copy->status);
        $this->assertSame([$this->catalog['places'][0]->id], $copy->attractions()->pluck('attractions.id')->all());
        $this->assertSame(1, $copy->destinations()->count());
        $this->assertSame(0, DB::table('itinerary_versions')->where('trip_id', $copy->id)->count());

        $this->actingAs(ItineraryFixture::traveler())->post(route('traveler.trips.duplicate', $this->trip))->assertForbidden();
    }
}
