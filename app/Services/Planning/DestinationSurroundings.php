<?php

namespace App\Services\Planning;

use App\Algorithms\Haversine;
use App\Models\Place;
use App\Services\Geographic\PlaceNameNormalizer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Named OpenStreetMap places around a destination, for trips whose attraction catalog is thin or empty. They are
 * suggestions only: nothing here has been reviewed, and every use in a plan says so.
 */
final class DestinationSurroundings
{
    private const NEEDED = ['sights' => ['attractions', 'viewpoints', 'historic', 'museums', 'religious', 'parks'],
        'food' => ['restaurants', 'cafes'], 'lodging' => ['accommodation']];

    public function __construct(private PlaceNameNormalizer $names) {}

    /**
     * @param  array<string, array>  $destinations  Label and coordinates by region key.
     * @param  array<string, array>  $known  Catalog places already offered to the planner (label and point).
     * @param  list<string>  $interests  Names of the traveller's interests.
     * @return array<string, array{sights: list<array>, food: list<string>, lodging: list<string>}>
     */
    public function for(array $destinations, array $known, array $interests, int $days): array
    {
        $empty = ['sights' => [], 'food' => [], 'lodging' => []];
        if (! Schema::hasTable('places')) {
            return array_map(fn () => $empty, $destinations);
        }
        $names = [];
        foreach ($known as $place) {
            $names[$this->names->normalizeForComparison($place['label'])] = true;
        }
        foreach ($destinations as $destination) {
            // The town itself is mapped too. It is where the traveller already is.
            $names[$this->names->normalizeForComparison($destination['label'])] = true;
        }

        return array_map(function ($destination) use ($empty, $names, $interests, $days) {
            if ($destination['latitude'] === null || $destination['longitude'] === null) {
                return $empty;
            }
            $lat = (float) $destination['latitude'];
            $lng = (float) $destination['longitude'];
            $found = $this->near($lat, $lng);
            $list = fn (string $kind) => $found->filter(fn ($row) => in_array($row['category'], self::NEEDED[$kind], true));

            return [
                'sights' => $this->sights($list('sights'), $names, $interests, $days),
                'food' => $list('food')->take(3)->pluck('label')->all(),
                'lodging' => $list('lodging')->take(3)->pluck('label')->all(),
            ];
        }, $destinations);
    }

    /** Nearest first, one entry per name. */
    private function near(float $lat, float $lng): Collection
    {
        $radius = (float) config('planner.surroundings.radius_km');
        $dLat = $radius / 111;
        $dLng = $radius / (111 * max(0.1, cos(deg2rad($lat))));

        return Place::query()->join('place_categories as category', 'category.id', '=', 'places.place_category_id')
            ->whereIn('category.slug', array_merge(...array_values(self::NEEDED)))
            ->whereBetween('places.latitude', [$lat - $dLat, $lat + $dLat])->whereBetween('places.longitude', [$lng - $dLng, $lng + $dLng])
            ->where('places.is_stale', false)->whereNull('places.merged_into_place_id')
            ->where(fn ($query) => $query->whereNull('places.subcategory')->orWhereNotIn('places.subcategory', config('planner.surroundings.ignored_types')))
            ->orderBy('places.id')->limit(4000)
            ->get(['places.id', 'places.name', 'places.name_en', 'places.latitude', 'places.longitude', 'places.wikidata_id', 'category.slug as category_slug'])
            ->reject(fn ($place) => $this->names->isSyntheticFallbackName($place->name)
                || preg_match(config('planner.surroundings.ignored_names'), $place->name.' '.$place->name_en))
            ->map(fn ($place) => ['id' => $place->id, 'label' => $place->name_en ?: $place->name, 'category' => $place->category_slug,
                'notable' => $place->wikidata_id !== null,
                'latitude' => (string) $place->latitude, 'longitude' => (string) $place->longitude,
                'km' => round(Haversine::kilometers($lat, $lng, (float) $place->latitude, (float) $place->longitude), 2)])
            ->filter(fn ($row) => $row['km'] <= $radius)
            ->sortBy([['km', 'asc'], ['id', 'asc']])
            ->unique(fn ($row) => $this->names->normalizeForComparison($row['label']))->values();
    }

    private function sights(Collection $rows, array $known, array $interests, int $days): array
    {
        $weights = config('planner.surroundings.weights');
        foreach (config('planner.surroundings.interests') as $words => $categories) {
            if (preg_match('/'.$words.'/i', implode(' ', $interests))) {
                foreach ($categories as $category) {
                    $weights[$category] = ($weights[$category] ?? 0) + 0.5;
                }
            }
        }
        $rows = $rows->reject(fn ($row) => isset($known[$this->names->normalizeForComparison($row['label'])]))
            ->map(fn ($row) => $row + ['score' => ($weights[$row['category']] ?? 0) + ($row['notable'] ? (float) config('planner.surroundings.notable') : 0) - $row['km'] / (float) config('planner.surroundings.radius_km')])
            ->sortBy([['score', 'desc'], ['id', 'asc']])->values()->all();
        // Alternate between kinds of place, so a town with forty shrines still offers its viewpoint.
        $picked = $used = [];
        $limit = min((int) config('planner.surroundings.max_sights'), 3 * $days);
        while ($rows && count($picked) < $limit) {
            $best = null;
            foreach ($rows as $index => $row) {
                $value = $row['score'] - 0.6 * ($used[$row['category']] ?? 0);
                if ($best === null || $value > $best[1]) {
                    $best = [$index, $value];
                }
            }
            $row = $rows[$best[0]];
            unset($rows[$best[0]]);
            $used[$row['category']] = ($used[$row['category']] ?? 0) + 1;
            $picked[] = array_diff_key($row, ['score' => true, 'notable' => true]);
        }

        return $picked;
    }
}
