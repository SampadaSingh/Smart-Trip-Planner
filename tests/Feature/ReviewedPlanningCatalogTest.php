<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\User;
use App\Services\Planning\OpeningHoursService;
use App\Services\Planning\PlanningReadinessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PlanningCatalogFixture;
use Tests\TestCase;

class ReviewedPlanningCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function payload(Attraction $place, array $data = []): array
    {
        return array_replace(['name' => $place->name, 'destination_id' => $place->destination_id, 'verification_status' => $place->verification_status, 'is_active' => 1], $data);
    }

    private function weekly(array $open = []): array
    {
        $rows = [];
        foreach (range(0, 6) as $day) {
            $matches = array_values(array_filter($open, fn ($row) => $row['day_of_week'] === $day));
            array_push($rows, ...($matches ?: [['day_of_week' => $day, 'is_closed' => true]]));
        }

        return $rows;
    }

    public function test_small_isolated_dataset_is_catalog_ready_without_claiming_real_operational_data(): void
    {
        $data = PlanningCatalogFixture::dataset();
        foreach ($data['places'] as $place) {
            $this->assertTrue(app(PlanningReadinessService::class)->check($place)['ready']);
            $this->assertSame(PlanningCatalogFixture::EVIDENCE, $place->fee_source_notes);
        }
        $this->assertTrue($data['mode']->isSupported());
        $this->assertSame('per_vehicle', $data['rate']->fare_basis);
        $this->assertSame(3, $data['destination']->attractions()->count());
    }

    public function test_unknown_fee_and_explicit_zero_are_distinct_and_editor_reopens_with_curated_data(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $this->actingAs($this->admin())->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['entrance_fee' => '', 'fee_currency' => 'usd', 'fee_basis' => 'per_group', 'estimated_visit_minutes' => 90, 'accessibility_notes' => 'Reviewed fixture access']))->assertSessionHasNoErrors();
        $this->assertNull($place->fresh()->entrance_fee);
        $this->assertFalse(app(PlanningReadinessService::class)->check($place->fresh())['ready']);
        $this->get(route('geographic.places.show', $place))->assertOk()->assertSee('Not listed; check before you go')->assertDontSee('Quality score')->assertDontSee('Verification status')->assertDontSee('Planning information incomplete');
        $this->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['entrance_fee' => '0']))->assertSessionHasNoErrors();
        $this->assertSame('0.00', $place->fresh()->entrance_fee);
        $this->get(route('admin.geographic.attractions.edit', $place))->assertOk()->assertSee('Reviewed fixture access')->assertViewHas('place', fn ($row) => $row->fee_currency === 'USD' && $row->fee_basis === 'per_group' && $row->estimated_visit_minutes === 90);
        $this->get(route('geographic.places.show', $place))->assertOk()->assertSee('<dd>Free', false);
        $this->assertTrue(app(PlanningReadinessService::class)->check($place->fresh())['ready']);
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_planning_values_are_rejected_without_mutating_the_attraction(array $values, string $field): void
    {
        $place = PlanningCatalogFixture::attraction();
        $before = $place->getAttributes();
        $this->actingAs($this->admin())->putJson(route('admin.geographic.attractions.update', $place), $this->payload($place, $values))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame($before, $place->fresh()->getAttributes());
    }

    public static function invalidValues(): array
    {
        return [
            'negative cost' => [['entrance_fee' => '-1'], 'entrance_fee'],
            'fractional minor unit' => [['entrance_fee' => '0.001'], 'entrance_fee'],
            'exponent cost' => [['entrance_fee' => '1e2'], 'entrance_fee'],
            'invalid currency' => [['fee_currency' => 'ZZZ'], 'fee_currency'],
            'invalid cost basis' => [['fee_basis' => 'per_bus'], 'fee_basis'],
            'zero duration' => [['estimated_visit_minutes' => 0], 'estimated_visit_minutes'],
            'fractional duration' => [['estimated_visit_minutes' => '1.5'], 'estimated_visit_minutes'],
            'invalid timezone' => [['hours_timezone' => 'Invalid/Timezone'], 'hours_timezone'],
            'future evidence' => [['coordinates_verified_at' => '2099-01-01'], 'coordinates_verified_at'],
            'raw OSM overwrite' => [['opening_hours' => '24/7'], 'opening_hours'],
            'raw OSM null overwrite' => [['opening_hours' => null], 'opening_hours'],
            'invalid coordinate source' => [['coordinate_source' => 'invented'], 'coordinate_source'],
            'invalid weekday' => [['weekly_hours' => [['day_of_week' => 7, 'is_closed' => true]]], 'weekly_hours.0.day_of_week'],
            'invalid exception date' => [['date_exceptions' => [['exception_date' => '2026-02-31', 'reason' => 'Fixture', 'is_closed' => true]]], 'date_exceptions.0.exception_date'],
        ];
    }

    public function test_weighted_tags_replace_only_when_submitted_and_inactive_or_zero_tags_do_not_establish_readiness(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $tag = $place->tags()->firstOrFail();
        $this->actingAs($this->admin())->putJson(route('admin.geographic.attractions.update', $place), $this->payload($place, ['tags' => [['tag_id' => $tag->id, 'weight' => '1.01']]]))->assertUnprocessable()->assertJsonValidationErrors('tags.0.weight');
        $this->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['tags' => [['tag_id' => $tag->id, 'weight' => '0.2500']]]))->assertSessionHasNoErrors();
        $this->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['name' => 'Only the name changed']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attraction_tags', ['attraction_id' => $place->id, 'tag_id' => $tag->id, 'weight' => '0.2500']);
        $tag->update(['is_active' => false]);
        $this->assertContains('interests', array_column(app(PlanningReadinessService::class)->check($place->fresh())['missing'], 'code'));
        $this->get(route('admin.geographic.attractions.edit', $place))->assertOk()->assertSee('(inactive)');
        $tag->update(['is_active' => true]);
        $this->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['tags' => [['tag_id' => $tag->id, 'weight' => 0]]]))->assertSessionHasNoErrors();
        $this->assertFalse(app(PlanningReadinessService::class)->check($place->fresh())['ready']);
        $this->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['tags_present' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(0, $place->tags()->count());
    }

    public function test_split_weekly_intervals_save_and_reopen_without_changing_raw_hours_source_or_saved_places(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $place->update(['osm_type' => 'node', 'osm_id' => 1234, 'osm_tags' => ['opening_hours' => 'Raw source'], 'curated_fields' => ['description']]);
        $traveler = User::factory()->create();
        $place->savedBy()->attach($traveler->id, ['created_at' => now()]);
        $weekly = $this->weekly([['day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '12:00'], ['day_of_week' => 1, 'opens_at' => '13:00', 'closes_at' => '17:00']]);
        $this->actingAs($this->admin())->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['weekly_hours' => $weekly]))->assertSessionHasNoErrors();
        $this->get(route('admin.geographic.attractions.edit', $place))->assertOk()->assertViewHas('weeklyRows', fn ($rows) => count($rows) === 8)->assertSee('Raw fixture text; retained separately');
        $this->assertSame(2, $place->weeklyHours()->where('day_of_week', 1)->count());
        $fresh = $place->fresh();
        $this->assertSame(1234, $fresh->osm_id);
        $this->assertSame(['opening_hours' => 'Raw source'], $fresh->osm_tags);
        $this->assertContains('description', $fresh->curated_fields);
        $this->assertContains('weekly_hours', $fresh->curated_fields);
        $this->assertDatabaseHas('saved_places', ['attraction_id' => $place->id, 'user_id' => $traveler->id]);
        $windows = app(OpeningHoursService::class)->forDate($fresh, '2026-12-07');
        $this->assertCount(2, $windows['windows']);
        $this->assertSame('2026-12-07T09:00:00+05:45', $windows['windows'][0]['opens_at']);
    }

    public function test_overnight_rules_and_whole_date_exceptions_have_explicit_local_calendar_behavior(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $weekly = $this->weekly([['day_of_week' => 1, 'opens_at' => '22:00', 'closes_at' => '02:00', 'closes_next_day' => true]]);
        $this->actingAs($this->admin())->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['weekly_hours' => $weekly]))->assertSessionHasNoErrors();
        $hours = app(OpeningHoursService::class);
        $tuesday = $hours->forDate($place->fresh(), '2026-12-08');
        $this->assertSame('2026-12-08T00:00:00+05:45', $tuesday['windows'][0]['opens_at']);
        $this->assertSame('2026-12-08T02:00:00+05:45', $tuesday['windows'][0]['closes_at']);
        $closure = ['exception_date' => '2026-12-08', 'is_closed' => true, 'reason' => 'Synthetic closure', 'verified_at' => today()->toDateString()];
        $this->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['date_exceptions' => [$closure]]))->assertSessionHasNoErrors();
        $this->assertSame('closed', $hours->forDate($place->fresh(), '2026-12-08')['status']);
        $this->assertSame('open', $hours->forDate($place->fresh(), '2026-12-07')['status']);
        $exception = array_replace($closure, ['is_closed' => false, 'opens_at' => '11:00', 'closes_at' => '13:00']);
        $this->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['date_exceptions' => [$exception]]))->assertSessionHasNoErrors();
        $windows = $hours->forDate($place->fresh(), '2026-12-08')['windows'];
        $this->assertCount(1, $windows);
        $this->assertSame('2026-12-08T11:00:00+05:45', $windows[0]['opens_at']);
        $this->get(route('admin.geographic.attractions.edit', ['attraction' => $place, 'availability_date' => '2026-12-08']))->assertOk()->assertSee('Synthetic closure');
    }

    #[DataProvider('invalidSchedules')]
    public function test_schedule_conflicts_and_ambiguous_times_are_rejected(array $rows, string $field): void
    {
        $place = PlanningCatalogFixture::attraction();
        $this->actingAs($this->admin())->putJson(route('admin.geographic.attractions.update', $place), $this->payload($place, ['hours_status' => 'draft', 'weekly_hours' => $rows]))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame(7, $place->weeklyHours()->count());
    }

    public static function invalidSchedules(): array
    {
        return [
            'same day overlap' => [[['day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '12:00'], ['day_of_week' => 1, 'opens_at' => '11:00', 'closes_at' => '13:00']], 'weekly_hours'],
            'overnight overlap' => [[['day_of_week' => 1, 'opens_at' => '22:00', 'closes_at' => '02:00', 'closes_next_day' => true], ['day_of_week' => 2, 'opens_at' => '01:00', 'closes_at' => '03:00']], 'weekly_hours'],
            'week wrap overlap' => [[['day_of_week' => 6, 'opens_at' => '22:00', 'closes_at' => '02:00', 'closes_next_day' => true], ['day_of_week' => 0, 'opens_at' => '01:00', 'closes_at' => '03:00']], 'weekly_hours'],
            'closed plus opening' => [[['day_of_week' => 1, 'is_closed' => true], ['day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '10:00']], 'weekly_hours'],
            'all-day plus opening' => [[['day_of_week' => 1, 'is_all_day' => true], ['day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '10:00']], 'weekly_hours'],
            'missing overnight flag' => [[['day_of_week' => 1, 'opens_at' => '22:00', 'closes_at' => '02:00']], 'weekly_hours.0.closes_at'],
            'zero length interval' => [[['day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '09:00']], 'weekly_hours.0.closes_at'],
            'closed with time' => [[['day_of_week' => 1, 'is_closed' => true, 'opens_at' => '09:00']], 'weekly_hours.0.opens_at'],
            'longer than day' => [[['day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '10:00', 'closes_next_day' => true]], 'weekly_hours.0.closes_at'],
        ];
    }

    public function test_exception_intervals_cannot_overlap_or_conflict_with_following_weekly_hours(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $base = ['exception_date' => '2026-12-07', 'reason' => 'Fixture', 'verified_at' => today()->toDateString()];
        $this->actingAs($this->admin())->putJson(route('admin.geographic.attractions.update', $place), $this->payload($place, ['date_exceptions' => [$base + ['opens_at' => '10:00', 'closes_at' => '12:00'], $base + ['opens_at' => '11:00', 'closes_at' => '13:00']]]))->assertUnprocessable()->assertJsonValidationErrors('date_exceptions');
        $this->putJson(route('admin.geographic.attractions.update', $place), $this->payload($place, ['date_exceptions' => [$base + ['opens_at' => '22:00', 'closes_at' => '10:00', 'closes_next_day' => true]]]))->assertUnprocessable()->assertJsonValidationErrors('date_exceptions');
    }

    public function test_missing_hours_never_mean_always_open_and_review_requires_all_weekdays_and_evidence(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $this->actingAs($this->admin())->putJson(route('admin.geographic.attractions.update', $place), $this->payload($place, ['weekly_hours' => [['day_of_week' => 1, 'is_all_day' => true]]]))->assertUnprocessable()->assertJsonValidationErrors('weekly_hours');
        $this->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['hours_status' => 'draft', 'weekly_hours' => [['day_of_week' => 1, 'is_all_day' => true]]]))->assertSessionHasNoErrors();
        $this->assertSame('unknown', app(OpeningHoursService::class)->forDate($place->fresh(), '2026-12-07')['status']);
        $this->assertContains('hours', array_column(app(PlanningReadinessService::class)->check($place->fresh())['missing'], 'code'));
        $this->putJson(route('admin.geographic.attractions.update', $place), $this->payload($place, ['hours_status' => 'reviewed', 'weekly_hours' => $this->weekly(), 'hours_source_notes' => null]))->assertUnprocessable()->assertJsonValidationErrors('hours_source_notes');
    }

    public function test_reviewed_hours_cannot_lose_evidence_without_an_explicit_downgrade(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $this->actingAs($this->admin())->putJson(route('admin.geographic.attractions.update', $place), $this->payload($place, ['hours_source_notes' => null]))->assertUnprocessable()->assertJsonValidationErrors('hours_source_notes');
        $this->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['hours_status' => 'draft', 'hours_source_notes' => null]))->assertSessionHasNoErrors();
        $this->assertSame('unknown', app(OpeningHoursService::class)->forDate($place->fresh(), '2026-12-07')['status']);
    }

    public function test_all_day_and_multiple_special_date_intervals_are_explicit_and_hours_can_be_cleared_to_unknown(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $this->actingAs($this->admin())->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['weekly_hours' => $this->weekly([['day_of_week' => 1, 'is_all_day' => true]])]))->assertSessionHasNoErrors();
        $windows = app(OpeningHoursService::class)->forDate($place->fresh(), '2026-12-07')['windows'];
        $this->assertSame('2026-12-07T00:00:00+05:45', $windows[0]['opens_at']);
        $this->assertSame('2026-12-08T00:00:00+05:45', $windows[0]['closes_at']);
        $base = ['exception_date' => '2026-12-07', 'reason' => 'Synthetic special schedule', 'verified_at' => today()->toDateString()];
        $this->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['date_exceptions' => [$base + ['opens_at' => '10:00', 'closes_at' => '12:00'], $base + ['opens_at' => '12:00', 'closes_at' => '13:00']]]))->assertSessionHasNoErrors();
        $this->assertCount(2, app(OpeningHoursService::class)->forDate($place->fresh(), '2026-12-07')['windows']);
        $this->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['hours_status' => 'unknown', 'weekly_hours_present' => 1, 'date_exceptions_present' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(0, $place->weeklyHours()->count());
        $this->assertSame(0, $place->dateExceptions()->count());
        $this->assertSame('unknown', app(OpeningHoursService::class)->forDate($place->fresh(), '2026-12-07')['status']);
    }

    public function test_planning_editors_reject_travelers_and_inactive_administrators_and_escape_evidence(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $url = route('admin.geographic.attractions.edit', $place);
        $this->get($url)->assertRedirect(route('login'));
        foreach ([User::factory()->create(), User::factory()->create(['role' => 'admin', 'is_active' => false])] as $user) {
            $this->actingAs($user)->get($url)->assertForbidden();
            $this->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['entrance_fee' => '0']))->assertForbidden();
        }
        $this->assertSame('100.00', $place->fresh()->entrance_fee);
        $place->update(['fee_source_notes' => '<script>invalid()</script>']);
        $this->actingAs($this->admin())->get($url)->assertOk()->assertSee('<script>invalid()</script>')->assertDontSee('<script>invalid()</script>', false);
        $this->get(route('geographic.places.show', $place))->assertOk()->assertDontSee('<script>invalid()</script>', false);
    }

    public function test_coordinate_review_and_inactive_references_are_reflected_in_readiness_and_unchanged_numeric_coordinates_keep_provenance(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $place->update(['coordinate_source' => 'osm_point']);
        $this->actingAs($this->admin())->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['latitude' => '27.7', 'longitude' => '85.3']))->assertSessionHasNoErrors();
        $this->assertSame('osm_point', $place->fresh()->coordinate_source);
        $this->put(route('admin.geographic.attractions.update', $place), $this->payload($place, ['latitude' => '27.8', 'longitude' => '85.3']))->assertSessionHasNoErrors();
        $this->assertNull($place->fresh()->coordinates_verified_at);
        $this->assertSame('administrator', $place->fresh()->coordinate_source);
        $place->category->update(['is_active' => false]);
        $place->destination->update(['is_active' => false]);
        $result = app(PlanningReadinessService::class)->check($place->fresh());
        foreach (['coordinates', 'category', 'destination'] as $code) {
            $this->assertContains($code, array_column($result['missing'], 'code'));
        }
    }
}
