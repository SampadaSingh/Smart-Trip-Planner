<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;

final class TrailPointSampler
{
    /** Choose actual vertices from a sourced walking path, never from an endpoint estimate. */
    public static function sample(array $coordinates): array
    {
        $distances = [0.0];
        $total = 0.0;
        foreach ($coordinates as $index => $point) {
            if ($index === 0) {
                continue;
            }
            $previous = $coordinates[$index - 1];
            $total += Haversine::meters($previous[1], $previous[0], $point[1], $point[0]);
            $distances[] = $total;
        }
        $spacing = max(400, $total / 6);
        $next = $spacing;
        $points = [];
        foreach ($coordinates as $index => $point) {
            if ($distances[$index] < $next || $total - $distances[$index] < 200) {
                continue;
            }
            $points[] = ['lat' => $point[1], 'lng' => $point[0], 'distance_meters' => (int) round($distances[$index])];
            $next = $distances[$index] + $spacing;
        }

        return $points;
    }
}
