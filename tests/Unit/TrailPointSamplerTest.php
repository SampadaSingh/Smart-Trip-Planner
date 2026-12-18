<?php

namespace Tests\Unit;

use App\Services\Geographic\TrailPointSampler;
use PHPUnit\Framework\TestCase;

class TrailPointSamplerTest extends TestCase
{
    public function test_points_are_original_path_vertices_with_distance_from_the_start(): void
    {
        $line = [[85.3, 27.7], [85.305, 27.704], [85.31, 27.708], [85.315, 27.712], [85.32, 27.716]];
        $points = TrailPointSampler::sample($line);

        $this->assertNotEmpty($points);
        foreach ($points as $point) {
            $this->assertContains([$point['lng'], $point['lat']], $line);
            $this->assertGreaterThan(0, $point['distance_meters']);
        }
        $this->assertSame([], TrailPointSampler::sample([[85.3, 27.7], [85.30001, 27.70001]]));
    }
}
