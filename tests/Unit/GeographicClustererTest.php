<?php

namespace Tests\Unit;

use App\Algorithms\GeographicClusterer;
use App\Data\DirectedTravelMatrix;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class GeographicClustererTest extends TestCase
{
    public function test_groups_nearby_places_across_the_dateline_using_actual_directed_capacity(): void
    {
        $places = [
            'x' => ['location' => 'x', 'destination' => 'west', 'latitude' => 0, 'longitude' => 179.9, 'visit_seconds' => 25, 'mandatory' => true],
            'y' => ['location' => 'y', 'destination' => 'west', 'latitude' => 0, 'longitude' => -179.9, 'visit_seconds' => 25],
            'z' => ['location' => 'z', 'destination' => 'east', 'latitude' => 0, 'longitude' => 35, 'visit_seconds' => 20],
        ];
        $days = [
            'd2' => ['start' => 's', 'end' => 't', 'capacity_seconds' => 100, 'max_visits' => 2],
            'd1' => ['start' => 's', 'end' => 't', 'capacity_seconds' => 80, 'max_visits' => 2],
        ];
        $leg = fn ($seconds) => ['seconds' => $seconds, 'meters' => $seconds * 20];
        $matrix = new DirectedTravelMatrix([
            's' => ['x' => $leg(10), 'y' => $leg(25), 'z' => $leg(10)],
            'x' => ['y' => $leg(10), 'z' => null, 't' => $leg(10)],
            'y' => ['x' => null, 'z' => null, 't' => $leg(10)],
            'z' => ['x' => null, 'y' => null, 't' => $leg(10)],
        ]);
        $clusterer = new GeographicClusterer;

        $result = $clusterer->group($places, $days, $matrix, ['west' => 1, 'east' => 1]);

        $this->assertSame('grouped', $result['status']);
        $this->assertSame(['order' => ['x', 'y'], 'visit_seconds' => 50, 'travel_seconds' => 30], $result['groups']['d1']);
        $this->assertSame(['z'], $result['groups']['d2']['order']);
        $this->assertSame([], $result['unassigned']);
        $this->assertSame($result, $clusterer->group(array_reverse($places, true), array_reverse($days, true), $matrix, ['east' => 1, 'west' => 1]));
    }

    public function test_reports_unreachable_mandatory_missing_coordinates_capacity_and_coverage(): void
    {
        $day = ['d' => ['start' => 's', 'end' => null, 'capacity_seconds' => 30, 'max_visits' => 2]];
        $place = ['location' => 'x', 'destination' => 'west', 'latitude' => 1, 'longitude' => 1, 'visit_seconds' => 20, 'mandatory' => true];
        $clusterer = new GeographicClusterer;

        $result = $clusterer->group(['x' => $place, 'y' => array_replace($place, ['location' => 'y', 'visit_seconds' => 31]),
            'z' => array_replace($place, ['location' => 'z', 'latitude' => null])], $day, new DirectedTravelMatrix(['s' => ['x' => null]]), ['west' => 1]);

        $this->assertSame('infeasible', $result['status']);
        $this->assertSame(['unreachable_leg', 'day_capacity', 'missing_place_data'], array_column($result['unassigned'], 'code'));
        $this->assertContains('unknown_destination_coverage', array_column($result['reasons'], 'code'));
        $this->assertSame('incomplete_data', $clusterer->group(['x' => $place], $day, new DirectedTravelMatrix([]))['status']);
    }

    public function test_farthest_seed_and_nearest_assignment_use_great_circle_proximity_when_road_times_tie(): void
    {
        $places = [];
        $legs = [];
        foreach (['a' => 179.9, 'b' => -179.9, 'c' => 20.0, 'd' => 20.1] as $id => $longitude) {
            $places[$id] = ['location' => $id, 'destination' => 'region', 'latitude' => 0, 'longitude' => $longitude, 'visit_seconds' => 10];
            $legs[$id] = array_fill_keys(['a', 'b', 'c', 'd'], ['seconds' => 10, 'meters' => 1000]);
        }
        $legs['s'] = array_fill_keys(array_keys($places), ['seconds' => 10, 'meters' => 1000]);
        $days = array_fill_keys(['d1', 'd2'], ['start' => 's', 'end' => null, 'max_visits' => 2, 'capacity_seconds' => 60]);

        $result = (new GeographicClusterer)->group($places, $days, new DirectedTravelMatrix($legs));

        $this->assertSame('grouped', $result['status']);
        $this->assertSame(['b', 'a'], $result['groups']['d1']['order']);
        $this->assertSame(['d', 'c'], $result['groups']['d2']['order']);
        $this->assertSame(20, $result['groups']['d1']['travel_seconds']);
    }

    public function test_rejects_out_of_range_coordinates(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new GeographicClusterer)->group(['x' => [
            'location' => 'x', 'destination' => 'east', 'latitude' => 91, 'longitude' => 1, 'visit_seconds' => 30,
        ]], [], new DirectedTravelMatrix([]));
    }
}
