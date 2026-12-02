<?php

namespace Tests\Feature;

use App\Algorithms\GeographicClusterer;
use App\Algorithms\Knapsack;
use App\Algorithms\NearestNeighbor;
use App\Algorithms\PreferenceScorer;
use App\Algorithms\ScheduleOptimizer;
use App\Services\Planning\PlanningSnapshotFactory;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\Support\PlanningCatalogFixture;
use Tests\TestCase;

class PlanningSnapshotFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_reviewed_catalog_party_costs_and_directed_osrm_feed_the_pure_pipeline(): void
    {
        Http::preventStrayRequests();
        Http::fake(['router.project-osrm.org/table/*' => Http::response([
            'code' => 'Ok',
            'distances' => [[0, 1000, 1800], [null, 0, 2100], [1500, 2300, 0]],
            'durations' => [[0, 180, 310], [null, 0, 360], [300, 400, 0]],
        ])]);
        $place = PlanningCatalogFixture::attraction();
        $factory = app(PlanningSnapshotFactory::class);
        $date = '2026-12-07';
        $hours = $factory->openingHours($place, new DateTimeImmutable('2026-12-07T08:00:00+05:45'), new DateTimeImmutable('2026-12-07T17:00:00+05:45'));
        $points = [
            's' => ['latitude' => 27.6, 'longitude' => 85.2],
            'b' => ['latitude' => 27.8, 'longitude' => 85.4],
            'a' => ['latitude' => $place->latitude, 'longitude' => $place->longitude],
        ];
        $matrix = $factory->roadMatrix($points, 'driving', [
            'a' => ['b' => ['cost_minor' => 200]],
            'b' => ['s' => ['cost_minor' => 300]],
            's' => ['a' => ['cost_minor' => 100]],
        ]);

        $required = $factory->partyCost($place->entrance_fee, $place->fee_currency, 'NPR', 2);
        $ranking = (new PreferenceScorer)->rank(['b' => ['interests' => ['culture' => 1]]], ['culture' => 1]);
        $selected = (new Knapsack)->select(['b' => ['cost_minor' => 5000, 'utility' => (int) ($ranking['ranked'][0]['score'] * 100)]],
            25600, ['mandatory_admission' => $required, 'provisional_road' => 600]);
        $optional = ['b' => ['location' => 'b', 'destination' => 'city', 'visit_seconds' => 2400] + $points['b']];
        $places = ['a' => ['location' => 'a', 'destination' => 'city', 'visit_seconds' => 3600, 'mandatory' => true] + $points['a']]
            + array_intersect_key($optional, array_fill_keys($selected['selected_ids'], true));
        foreach ($places as &$candidate) {
            $candidate['latitude'] = (float) $candidate['latitude'];
            $candidate['longitude'] = (float) $candidate['longitude'];
        }
        unset($candidate);
        $grouped = (new GeographicClusterer)->group($places, [
            $date => ['start' => 's', 'end' => 's', 'max_visits' => 2, 'capacity_seconds' => 32400],
        ], $matrix, ['city' => 1]);
        $ids = $grouped['groups'][$date]['order'];
        $route = (new NearestNeighbor)->order(array_combine($ids, $ids), $matrix, 's', 's');
        $constraints = ['timezone' => 'Asia/Kathmandu', 'budget_minor' => 25600, 'required_destinations' => ['city' => 1],
            'days' => [$date => ['start' => '08:00', 'end' => '17:00', 'origin' => 's', 'endpoint' => 's']],
            'visits' => [
                'a' => ['location' => 'a', 'destination' => 'city', 'hours' => $hours, 'seconds' => 3600, 'cost_minor' => $required, 'mandatory' => true],
                'b' => ['location' => 'b', 'destination' => 'city', 'hours' => $hours, 'seconds' => 2400, 'cost_minor' => $selected['cost_minor']],
            ]];
        $scheduler = new ScheduleOptimizer;
        $schedule = $scheduler->optimize($constraints, [$date => $route['order']], $matrix);

        $this->assertSame(20000, $required);
        $this->assertSame(['b'], $selected['selected_ids']);
        $this->assertSame('grouped', $grouped['status']);
        $this->assertSame('unreachable', $matrix->status('b', 'a'));
        $this->assertSame('unknown', $matrix->status('s', 'missing'));
        $this->assertNull($matrix->leg('s', 'b')['cost_minor']);
        $this->assertSame('driving', $matrix->source['profile']);
        $this->assertSame(['a', 'b'], $route['order']);
        $this->assertSame(840.0, $route['cost']);
        $this->assertSame('feasible', $schedule['status']);
        $this->assertSame(25600, $schedule['total_cost_minor']);
        $this->assertSame('feasible', $scheduler->validate($constraints, $schedule['timeline'], $matrix)['status']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '85.3000000,27.7000000;85.4000000,27.8000000;85.2000000,27.6000000'));
    }

    public function test_opening_hours_keep_reviewed_closures_distinct_from_unknown_dates(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $place->weeklyHours()->where('day_of_week', 1)->update(['opens_at' => '22:00', 'closes_at' => '02:00', 'closes_next_day' => true]);
        $place->weeklyHours()->where('day_of_week', 2)->update(['opens_at' => null, 'closes_at' => null, 'is_closed' => true]);
        $factory = app(PlanningSnapshotFactory::class);
        $from = new DateTimeImmutable('2026-12-07T17:00:00+00:00');
        $until = new DateTimeImmutable('2026-12-07T19:00:00+00:00');
        $open = $factory->openingHours($place->fresh(), $from, $until);
        $place->dateExceptions()->create(['exception_date' => '2026-12-08', 'reason' => 'Synthetic closure', 'verified_at' => '2026-12-01', 'is_closed' => true]);
        $closed = $factory->openingHours($place->fresh(), $from, $until);
        $place->update(['hours_status' => 'draft']);
        $unknown = $factory->openingHours($place->fresh(), $from, $until);

        $this->assertSame(['2026-12-07', '2026-12-08'], array_keys($open['dates']));
        $this->assertSame($open['dates']['2026-12-07'][0][1], $open['dates']['2026-12-08'][0][0]);
        $this->assertSame([], $closed['dates']['2026-12-08']);
        $this->assertNull($unknown['dates']['2026-12-08']);
    }

    public function test_party_cost_distinguishes_zero_unknown_and_currency_mismatch(): void
    {
        $factory = app(PlanningSnapshotFactory::class);

        $this->assertSame(3075, $factory->partyCost('10.25', 'NPR', 'NPR', 3));
        $this->assertSame(0, $factory->partyCost('0.00', 'NPR', 'NPR', 2));
        $this->assertNull($factory->partyCost(null, 'NPR', 'NPR', 2));
        $this->assertNull($factory->partyCost('1.00', 'USD', 'NPR', 2));
        $this->expectException(InvalidArgumentException::class);
        $factory->partyCost(1.05, 'NPR', 'NPR', 1);
    }
}
