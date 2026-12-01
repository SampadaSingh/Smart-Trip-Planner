<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use InvalidArgumentException;

class OverpassService
{
    // Overpass filters intersect: https://dev.overpass-api.de/overpass-doc/en/full_data/area.html
    public function __construct(private ProviderClient $client) {}

    public function fetch(array $scope, array $categories = []): array
    {
        $available = config('geographic.categories');
        $categories = $categories ?: array_keys($available);
        foreach ($categories as $category) {
            if (! is_string($category) || ! isset($available[$category])) {
                throw new InvalidArgumentException('Choose a supported attraction category.');
            }
        }
        [$prefix, $region] = $this->region($scope);
        $queries = [];
        foreach (array_unique($categories) as $category) {
            foreach ($available[$category]['match'] as $key => $values) {
                foreach ($values as $value) {
                    $selector = $value === '*' ? '["'.$key.'"]' : '["'.$key.'"="'.$value.'"]';
                    $queries[] = 'nwr'.$selector.$region.';';
                }
            }
        }
        $outputLimit = (int) config('geographic.max_overpass_elements', 5000) + 1;
        $query = '[out:json][timeout:15][maxsize:16777216];'.$prefix.'('.implode('', $queries).');out center meta '.$outputLimit.';';

        return $this->client->request('overpass', '', ['data' => $query], function (array $data): array {
            if (isset($data['remark']) || ! isset($data['elements']) || ! is_array($data['elements']) || ! array_is_list($data['elements'])
                || count($data['elements']) > config('geographic.max_overpass_elements', 5000)) {
                throw new GeographicException('The map import returned incomplete or excessive data. Please choose a smaller area.');
            }
            foreach ($data['elements'] as $element) {
                if (! is_array($element)) {
                    throw new GeographicException('The map import returned invalid data.');
                }
            }

            return $data['elements'];
        }, 'POST');
    }

    private function region(array $scope): array
    {
        $hasBbox = array_key_exists('bbox', $scope);
        $hasArea = array_key_exists('area', $scope);
        $hasCenter = array_key_exists('lat', $scope) || array_key_exists('latitude', $scope);
        if ($hasArea) {
            if (filter_var($scope['area'], FILTER_VALIDATE_INT) === false || $scope['area'] < 1 || $scope['area'] > 9999999999) {
                throw new InvalidArgumentException('Provide a valid OpenStreetMap administrative area ID.');
            }
            $area = (int) $scope['area'];
            unset($scope['area']);
            [, $boundedRegion] = $this->region($scope);

            return ['area('.$area.')->.searchArea;', '(area.searchArea)'.$boundedRegion];
        }
        if ((int) $hasBbox + (int) $hasCenter !== 1) {
            throw new InvalidArgumentException('Choose exactly one bounded geographic scope.');
        }
        if ($hasBbox) {
            $bbox = $scope['bbox'];
            if (! is_array($bbox) || count($bbox) !== 4 || ! array_is_list($bbox) || count(array_filter($bbox, 'is_numeric')) !== 4) {
                throw new InvalidArgumentException('A bounding box needs south, west, north and east coordinates.');
            }
            [$south, $west, $north, $east] = array_map('floatval', $bbox);
            Haversine::validate($south, $west);
            Haversine::validate($north, $east);
            if ($south >= $north || $west >= $east || ($north - $south) * ($east - $west) > config('geographic.max_bbox_area', 1)) {
                throw new InvalidArgumentException('Choose a smaller non-crossing geographic bounding box.');
            }

            return ['', "({$south},{$west},{$north},{$east})"];
        }
        $lat = $scope['lat'] ?? $scope['latitude'] ?? null;
        $lng = $scope['lng'] ?? $scope['longitude'] ?? null;
        $radius = $scope['radius'] ?? null;
        if (! is_numeric($lat) || ! is_numeric($lng) || filter_var($radius, FILTER_VALIDATE_INT) === false || $radius < 1 || $radius > config('geographic.max_radius_meters', 25000)) {
            throw new InvalidArgumentException('Provide coordinates and a radius between 1 and 25000 meters.');
        }
        Haversine::validate((float) $lat, (float) $lng);

        return ['', '(around:'.(int) $radius.','.(float) $lat.','.(float) $lng.')'];
    }
}
