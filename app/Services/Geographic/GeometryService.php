<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use InvalidArgumentException;

class GeometryService
{
    public function representative(array $geometry): array
    {
        $budget = 0;
        $result = $this->resolve($geometry, $budget, 0);
        Haversine::validate($result['latitude'], $result['longitude']);

        return $result;
    }

    private function resolve(array $geometry, int &$budget, int $depth): array
    {
        if ($depth > 8) {
            throw new InvalidArgumentException('Geometry collection nesting limit exceeded.');
        }
        $type = $geometry['type'] ?? '';
        $coordinates = $geometry['coordinates'] ?? [];
        if ($type === 'GeometryCollection') {
            $results = [];
            foreach ($geometry['geometries'] ?? [] as $child) {
                $results[] = $this->resolve($child, $budget, $depth + 1);
            }
            if ($results === []) {
                throw new InvalidArgumentException('Empty geometry collection.');
            }
            usort($results, fn ($a, $b) => $b['rank'] <=> $a['rank']);

            return $results[0];
        }
        $level = match ($type) {
            'Point' => 0, 'MultiPoint', 'LineString' => 1, 'Polygon', 'MultiLineString' => 2, 'MultiPolygon' => 3,
            default => throw new InvalidArgumentException('Unsupported geometry type.'),
        };
        $points = [];
        $this->validateCoordinates($coordinates, $level, $points, $budget);
        if (($type === 'LineString' && count($coordinates) < 2) || ($type === 'MultiLineString' && array_filter($coordinates, fn ($line) => count($line) < 2))) {
            throw new InvalidArgumentException('A line needs at least two points.');
        }
        if (in_array($type, ['Polygon', 'MultiPolygon'], true)) {
            foreach ($type === 'Polygon' ? [$coordinates] : $coordinates as $polygon) {
                foreach ($polygon as $ring) {
                    if (count($ring) < 4 || array_map('floatval', array_slice($ring[0], 0, 2)) !== array_map('floatval', array_slice($ring[array_key_last($ring)], 0, 2))) {
                        throw new InvalidArgumentException('Polygon rings must be closed with at least four points.');
                    }
                }
            }
        }
        if ($type === 'Point') {
            return ['latitude' => (float) $coordinates[1], 'longitude' => (float) $coordinates[0], 'source' => 'osm_point', 'rank' => 1];
        }
        // A validated bounding-box midpoint is an approximate representative, not an entrance.
        // Unwrap longitudes around the first point to handle dateline-crossing shapes.
        $anchor = $points[0][0];
        $longitudes = array_map(fn ($point) => $anchor + fmod($point[0] - $anchor + 540, 360) - 180, $points);
        $latitudes = array_column($points, 1);
        $longitude = (min($longitudes) + max($longitudes)) / 2;
        $longitude = fmod($longitude + 540, 360) - 180;

        return ['latitude' => (min($latitudes) + max($latitudes)) / 2, 'longitude' => $longitude, 'source' => 'osm_bbox_midpoint', 'rank' => in_array($type, ['Polygon', 'MultiPolygon'], true) ? 3 : 2];
    }

    private function validateCoordinates(mixed $value, int $level, array &$points, int &$budget): void
    {
        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            throw new InvalidArgumentException('Missing or invalid coordinates.');
        }
        if ($level > 0) {
            foreach ($value as $child) {
                $this->validateCoordinates($child, $level - 1, $points, $budget);
            }

            return;
        }
        if (count($value) < 2 || ! is_numeric($value[0]) || ! is_numeric($value[1])) {
            throw new InvalidArgumentException('Invalid coordinate pair.');
        }
        Haversine::validate((float) $value[1], (float) $value[0]);
        if (++$budget > config('osm-import.max_geometry_points')) {
            throw new InvalidArgumentException('Geometry exceeds point budget.');
        }
        $points[] = [(float) $value[0], (float) $value[1]];
    }
}
