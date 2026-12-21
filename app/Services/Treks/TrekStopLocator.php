<?php

namespace App\Services\Treks;

use App\Models\Attraction;
use App\Models\Destination;
use App\Services\Geographic\PlaceNameNormalizer;

/**
 * Places a named trek stop using data the application already holds: the curated trek stops in
 * database/data/nepal_treks.php (with their aliases), then active destinations and attractions with the
 * same normalised name. A stop that matches nothing stays unplaced; coordinates are never guessed.
 */
final class TrekStopLocator
{
    /** Generic trailing words that published itineraries add to a stop name ("Tengboche Monastery"). */
    private const GENERIC_SUFFIXES = ['monastery', 'village', 'bazaar', 'viewpoint', 'view point', 'gompa'];

    /** @var array<string, array{name: string, latitude: float, longitude: float}>|null */
    private ?array $curated = null;

    public function __construct(private PlaceNameNormalizer $names, private ?string $file = null) {}

    /** @return array{name: string, latitude: float, longitude: float, source: string}|null */
    public function locate(?string $name): ?array
    {
        if ($name === null || trim($name) === '') {
            return null;
        }
        foreach ($this->variants($name) as $key) {
            if (isset($this->curated()[$key])) {
                return $this->curated()[$key] + ['source' => 'curated_trek_stop'];
            }
            $destination = Destination::where('is_active', true)->where('normalized_name', $key)->whereNotNull('latitude')
                ->orderByRaw("CASE destination_type WHEN 'city' THEN 0 WHEN 'town' THEN 1 WHEN 'village' THEN 2 ELSE 3 END")
                ->first(['name', 'latitude', 'longitude']);
            if ($destination !== null) {
                return ['name' => $destination->name, 'latitude' => (float) $destination->latitude, 'longitude' => (float) $destination->longitude, 'source' => 'destination'];
            }
            $attraction = Attraction::where('is_active', true)->where('normalized_name', $key)->whereNotNull('latitude')
                ->whereNull('merged_into_attraction_id')->orderByDesc('quality_score')->first(['name', 'latitude', 'longitude']);
            if ($attraction !== null) {
                return ['name' => $attraction->name, 'latitude' => (float) $attraction->latitude, 'longitude' => (float) $attraction->longitude, 'source' => 'attraction'];
            }
        }

        return null;
    }

    /** A comparison key shared by a stop and its aliases, for matching days between two itineraries. */
    public function key(?string $name): ?string
    {
        if ($name === null || trim($name) === '') {
            return null;
        }
        foreach ($this->variants($name) as $key) {
            if (isset($this->curated()[$key])) {
                return $this->names->normalizeForComparison($this->curated()[$key]['name']);
            }
        }

        return $this->variants($name)[0] ?? null;
    }

    /** @return list<string> */
    private function variants(string $name): array
    {
        $key = $this->names->normalizeForComparison($name);
        $variants = [$key];
        foreach (self::GENERIC_SUFFIXES as $suffix) {
            if (str_ends_with($key, ' '.$suffix)) {
                $variants[] = trim(substr($key, 0, -strlen($suffix)));
            }
        }

        return array_values(array_unique(array_filter($variants)));
    }

    private function curated(): array
    {
        if ($this->curated !== null) {
            return $this->curated;
        }
        $this->curated = [];
        $file = $this->file ?? database_path('data/nepal_treks.php');
        $routes = is_file($file) ? require $file : [];
        foreach ($routes as $route) {
            foreach ($route['stops'] ?? [] as $stop => [$lat, $lng, $aliases]) {
                foreach ([$stop, ...$aliases] as $alias) {
                    $this->curated[$this->names->normalizeForComparison($alias)] ??= ['name' => $stop, 'latitude' => (float) $lat, 'longitude' => (float) $lng];
                }
            }
        }

        return $this->curated;
    }
}
