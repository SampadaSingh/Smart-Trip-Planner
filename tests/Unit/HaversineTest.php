<?php

namespace Tests\Unit;

use App\Algorithms\Haversine;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HaversineTest extends TestCase
{
    public function test_known_coordinate_pairs_units_and_symmetry(): void
    {
        $this->assertSame(0.0, Haversine::meters(27.7172, 85.324, 27.7172, 85.324));
        $this->assertEqualsWithDelta(111194.9266, Haversine::meters(0, 0, 0, 1), 0.001);
        $this->assertEqualsWithDelta(5570222.1797, Haversine::meters(40.7128, -74.006, 51.5074, -0.1278), 0.01);
        $this->assertEqualsWithDelta(111.1949266, Haversine::kilometers(0, 0, 0, 1), 0.000001);
        $this->assertEqualsWithDelta(Haversine::meters(27.7, 85.3, 28.2, 83.9), Haversine::meters(28.2, 83.9, 27.7, 85.3), 0.000001);
    }

    public function test_antipodes_dateline_and_poles_remain_finite(): void
    {
        $this->assertEqualsWithDelta(20015086.796, Haversine::meters(0, 0, 0, 180), 0.01);
        $this->assertEqualsWithDelta(22238.985, Haversine::meters(0, 179.9, 0, -179.9), 0.01);
        $this->assertEqualsWithDelta(0, Haversine::meters(90, -180, 90, 180), 0.000001);
    }

    #[DataProvider('invalidCoordinates')]
    public function test_invalid_coordinates_are_rejected(float $latitude, float $longitude): void
    {
        $this->expectException(InvalidArgumentException::class);
        Haversine::meters(0, 0, $latitude, $longitude);
    }

    public static function invalidCoordinates(): array
    {
        return [[90.001, 0], [-90.001, 0], [0, 180.001], [0, -180.001], [NAN, 0], [0, INF], [-INF, 0]];
    }
}
