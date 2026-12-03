<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use App\Models\Attraction;
use App\Models\Destination;
use App\Models\Place;
use App\Models\PlaceAlias;
use App\Models\PlaceDuplicateCandidate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class PlaceMatchingService
{
    /**
     * Sub-features that often share names near a parent monument or complex
     * and must NEVER be automatically merged.
     */
    private const SUBFEATURE_KEYWORDS = [
        'viewpoint',
        'trail',
        'trailhead',
        'entrance',
        'gate',
        'ticket',
        'counter',
        'parking',
        'museum',
        'temple complex',
        'complex',
        'courtyard',
        'pond',
        'tower',
        'information center',
    ];

    /**
     * Category compatibility clusters; cross-cluster pairs require conflict review.
     *
     * @var array<string, list<string>>
     */
    private const CATEGORY_GROUPS = [
        'heritage_culture' => ['attractions', 'historic', 'museums', 'religious', 'heritage', 'culture', 'temples-and-religious-sites', 'historical-sites', 'parks-and-gardens'],
        'nature_scenic' => ['parks', 'viewpoints', 'nature', 'parks-and-gardens', 'natural-attractions'],
        'food_drink' => ['restaurants', 'cafes'],
        'lodging' => ['hotels', 'guesthouses', 'resorts'],
        'health' => ['hospitals', 'pharmacies'],
        'transport' => ['bus_stations', 'airports'],
        'retail' => ['shopping'],
        'entertainment' => ['entertainment'],
        'utilities' => ['toilets', 'atms'],
    ];

    public function __construct(private PlaceNameNormalizer $normalizer) {}

    /**
     * Compare two records (Attraction, Destination, Place, or normalized candidate arrays).
     */
    public function compare(Model|array $left, Model|array $right): array
    {
        $a = $this->normalizeCandidate($left);
        $b = $this->normalizeCandidate($right);

        $signals = [];
        $blocking = [];

        $distanceMeters = $this->distanceMeters($a, $b);
        $signals['distance_meters'] = $distanceMeters;

        $sameOsmIdentity = $a['osm_type'] !== null
            && $b['osm_type'] !== null
            && $a['osm_id'] !== null
            && $b['osm_id'] !== null
            && $a['osm_type'] === $b['osm_type']
            && (int) $a['osm_id'] === (int) $b['osm_id'];
        $signals['same_osm_identity'] = $sameOsmIdentity;

        $crossOsmRepresentation = $a['osm_type'] !== null
            && $b['osm_type'] !== null
            && $a['osm_type'] !== $b['osm_type'];
        $signals['cross_osm_representation'] = $crossOsmRepresentation;

        $sameWikidata = $a['wikidata_id'] !== null && $b['wikidata_id'] !== null
            && strcasecmp($a['wikidata_id'], $b['wikidata_id']) === 0;
        $signals['same_wikidata_id'] = $sameWikidata;

        $sameGeonames = $a['geonames_id'] !== null && $b['geonames_id'] !== null
            && (int) $a['geonames_id'] === (int) $b['geonames_id'];
        $signals['same_geonames_id'] = $sameGeonames;

        $sameOfficialUrl = $a['normalized_url'] !== null && $b['normalized_url'] !== null
            && $a['normalized_url'] === $b['normalized_url'];
        $signals['same_official_url'] = $sameOfficialUrl;

        $nameSimilarity = $this->bestNameSimilarity($a, $b);
        $signals['name_similarity'] = $nameSimilarity;

        $sameDestination = $a['destination_id'] !== null && $b['destination_id'] !== null
            ? ((int) $a['destination_id'] === (int) $b['destination_id'])
            : null;
        $signals['same_destination'] = $sameDestination;

        $categoryCompatible = $this->categoriesCompatible($a['category_slug'], $b['category_slug'], $a['place_type'], $b['place_type']);
        $signals['category_compatible'] = $categoryCompatible;

        // Evaluate strict non-auto-merge guards from Requirement 5
        $isDistrictVsAttraction = ($a['entity_kind'] === 'destination' && $b['entity_kind'] !== 'destination')
            || ($b['entity_kind'] === 'destination' && $a['entity_kind'] !== 'destination');
        if ($isDistrictVsAttraction) {
            $blocking[] = 'district_or_region_vs_attraction';
        }

        $farThresholdMeters = ($a['entity_kind'] === 'destination' && $b['entity_kind'] === 'destination') ? 15000.0 : 1000.0;
        if ($distanceMeters !== null && $distanceMeters > $farThresholdMeters) {
            $blocking[] = 'coordinates_far_apart';
        }

        if ($categoryCompatible === false) {
            $blocking[] = 'incompatible_categories';
        }

        if ($this->officialSourcesContradict($a, $b)) {
            $blocking[] = 'contradicting_official_sources';
        }

        if ($this->hasSubfeatureDistinction($a, $b)) {
            $blocking[] = 'distinct_subfeature_or_complex';
        }

        // Compute deterministic score and confidence level
        $score = 0.0;
        if ($sameOsmIdentity) {
            $score += 65.0;
        }
        if ($sameWikidata) {
            $score += 45.0;
        }
        if ($sameGeonames) {
            $score += 40.0;
        }
        if ($sameOfficialUrl) {
            $score += 20.0;
        }
        $score += $nameSimilarity * 38.0;
        if ($distanceMeters !== null) {
            if ($distanceMeters <= 50) {
                $score += 22.0;
            } elseif ($distanceMeters <= 200) {
                $score += 16.0;
            } elseif ($distanceMeters <= 500) {
                $score += 8.0;
            }
        }
        if ($sameDestination === true) {
            $score += 5.0;
        }
        if ($categoryCompatible === false) {
            $score -= 25.0;
        }
        $score = max(0.0, min(100.0, round($score, 2)));

        $hasIdMatch = $sameOsmIdentity || $sameWikidata || $sameGeonames;
        $hasStrongEvidence = ($sameWikidata || $sameGeonames || ($sameOfficialUrl && $nameSimilarity >= 0.70))
            || ($nameSimilarity >= 0.90 && $distanceMeters !== null && $distanceMeters <= 180.0);
        $hasPossibleEvidence = $nameSimilarity >= 0.80 && ($distanceMeters === null || $distanceMeters <= ($a['entity_kind'] === 'destination' ? 25000.0 : 800.0));

        if ($sameOsmIdentity && $blocking === []) {
            $confidence = 'exact_match';
        } elseif ($hasIdMatch && $blocking === [] && ($distanceMeters === null || $distanceMeters <= 500.0)) {
            $confidence = 'exact_match';
        } elseif ($hasStrongEvidence && $blocking === []) {
            $confidence = 'strong_match';
        } elseif (($hasIdMatch || $hasStrongEvidence || ($nameSimilarity >= 0.85 && ($distanceMeters === null || $distanceMeters <= 500.0))) && $blocking !== []) {
            $confidence = 'conflict_requires_review';
        } elseif ($hasPossibleEvidence) {
            $confidence = $blocking !== [] ? 'conflict_requires_review' : 'possible_match';
        } else {
            $confidence = 'no_match';
        }

        $canAutoMerge = $blocking === []
            && in_array($confidence, ['exact_match', 'strong_match'], true)
            && ($sameOsmIdentity || $sameWikidata || $sameGeonames || ($crossOsmRepresentation && $nameSimilarity >= 0.94 && $distanceMeters !== null && $distanceMeters <= 150.0));

        return [
            'confidence_level' => $confidence,
            'match_score' => $score,
            'distance_meters' => $distanceMeters !== null ? round($distanceMeters, 2) : null,
            'signals' => $signals,
            'blocking_reasons' => array_values(array_unique($blocking)),
            'can_auto_merge' => $canAutoMerge,
        ];
    }

    /**
     * Scan catalog records for potential duplicates and store pending candidate pairs.
     *
     * @return array{scanned_destinations: int, scanned_attractions: int, candidates_found: int}
     */
    public function scanAndRecordCandidates(bool $persist = true): array
    {
        $destinations = Destination::with('aliases')->orderBy('id')->get();
        $attractions = Attraction::with(['aliases', 'category'])->whereNull('merged_into_attraction_id')->orderBy('id')->get();

        $found = [];

        // Compare Destinations pairwise
        $destCount = $destinations->count();
        for ($i = 0; $i < $destCount; $i++) {
            for ($j = $i + 1; $j < $destCount; $j++) {
                $result = $this->compare($destinations[$i], $destinations[$j]);
                if ($result['confidence_level'] !== 'no_match') {
                    $found[] = [
                        'left_type' => 'destination',
                        'left_id' => $destinations[$i]->id,
                        'right_type' => 'destination',
                        'right_id' => $destinations[$j]->id,
                        'result' => $result,
                    ];
                }
            }
        }

        // Compare Attractions pairwise
        $attrCount = $attractions->count();
        for ($i = 0; $i < $attrCount; $i++) {
            for ($j = $i + 1; $j < $attrCount; $j++) {
                $left = $attractions[$i];
                $right = $attractions[$j];
                // Fast spatial/ID pre-filter before full comparison
                $shareId = ($left->wikidata_id && $left->wikidata_id === $right->wikidata_id)
                    || ($left->geonames_id && $left->geonames_id === $right->geonames_id)
                    || ($left->destination_id === $right->destination_id);
                $close = $left->latitude !== null && $left->longitude !== null && $right->latitude !== null && $right->longitude !== null
                    && abs((float) $left->latitude - (float) $right->latitude) < 0.05
                    && abs((float) $left->longitude - (float) $right->longitude) < 0.05;
                $sameName = $left->normalized_name && $left->normalized_name === $right->normalized_name;

                if (! $shareId && ! $close && ! $sameName) {
                    continue;
                }

                $result = $this->compare($left, $right);
                if ($result['confidence_level'] !== 'no_match') {
                    $found[] = [
                        'left_type' => 'attraction',
                        'left_id' => $left->id,
                        'right_type' => 'attraction',
                        'right_id' => $right->id,
                        'result' => $result,
                    ];
                }
            }
        }

        if ($persist) {
            DB::transaction(function () use ($found): void {
                foreach ($found as $item) {
                    $existing = PlaceDuplicateCandidate::where([
                        'left_type' => $item['left_type'],
                        'left_id' => $item['left_id'],
                        'right_type' => $item['right_type'],
                        'right_id' => $item['right_id'],
                    ])->first();

                    if ($existing && $existing->status !== 'pending') {
                        continue;
                    }

                    PlaceDuplicateCandidate::updateOrCreate(
                        [
                            'left_type' => $item['left_type'],
                            'left_id' => $item['left_id'],
                            'right_type' => $item['right_type'],
                            'right_id' => $item['right_id'],
                        ],
                        [
                            'confidence_level' => $item['result']['confidence_level'],
                            'match_score' => $item['result']['match_score'],
                            'distance_meters' => $item['result']['distance_meters'],
                            'match_signals' => $item['result']['signals'],
                            'blocking_reasons' => $item['result']['blocking_reasons'],
                            'status' => 'pending',
                        ]
                    );
                }
            });
        }

        return [
            'scanned_destinations' => $destCount,
            'scanned_attractions' => $attrCount,
            'candidates_found' => count($found),
            'candidates' => $found,
        ];
    }

    private function normalizeCandidate(Model|array $candidate): array
    {
        if ($candidate instanceof Destination) {
            $aliases = $candidate->relationLoaded('aliases')
                ? $candidate->aliases->pluck('alias')->all()
                : PlaceAlias::where('entity_type', 'destination')->where('entity_id', $candidate->id)->pluck('alias')->all();

            return [
                'entity_kind' => 'destination',
                'name' => $candidate->name,
                'aliases' => array_values(array_filter(array_unique([$candidate->name, $candidate->canonical_name, ...$aliases]))),
                'destination_id' => $candidate->parent_id ?? $candidate->id,
                'category_slug' => $candidate->destination_type,
                'place_type' => $candidate->destination_type,
                'latitude' => $candidate->latitude !== null ? (float) $candidate->latitude : null,
                'longitude' => $candidate->longitude !== null ? (float) $candidate->longitude : null,
                'osm_type' => $candidate->osm_type,
                'osm_id' => $candidate->osm_id,
                'wikidata_id' => $candidate->wikidata_id,
                'geonames_id' => $candidate->geonames_id,
                'official_source_id' => $candidate->authority_reference,
                'normalized_url' => $this->normalizeUrl($candidate->official_website),
            ];
        }

        if ($candidate instanceof Attraction) {
            $aliases = $candidate->relationLoaded('aliases')
                ? $candidate->aliases->pluck('alias')->all()
                : PlaceAlias::where('entity_type', 'attraction')->where('entity_id', $candidate->id)->pluck('alias')->all();

            return [
                'entity_kind' => 'attraction',
                'name' => $candidate->name,
                'aliases' => array_values(array_filter(array_unique([$candidate->name, $candidate->canonical_name, $candidate->local_name, ...$aliases]))),
                'destination_id' => $candidate->destination_id,
                'category_slug' => $candidate->category?->slug ?? $candidate->place_type,
                'place_type' => $candidate->subcategory ?? $candidate->place_type,
                'latitude' => $candidate->latitude !== null ? (float) $candidate->latitude : null,
                'longitude' => $candidate->longitude !== null ? (float) $candidate->longitude : null,
                'osm_type' => $candidate->osm_type,
                'osm_id' => $candidate->osm_id,
                'wikidata_id' => $candidate->wikidata_id,
                'geonames_id' => $candidate->geonames_id,
                'official_source_id' => $candidate->official_source_id,
                'normalized_url' => $this->normalizeUrl($candidate->website),
            ];
        }

        if ($candidate instanceof Place) {
            $names = array_values(array_filter(is_array($candidate->names) ? $candidate->names : []));

            return [
                'entity_kind' => 'place',
                'name' => $candidate->name,
                'aliases' => array_values(array_filter(array_unique([$candidate->name, $candidate->name_en, $candidate->name_ne, ...$names]))),
                'destination_id' => null,
                'category_slug' => $candidate->category?->slug ?? $candidate->subcategory,
                'place_type' => $candidate->subcategory ?? $candidate->category?->slug,
                'latitude' => (float) $candidate->latitude,
                'longitude' => (float) $candidate->longitude,
                'osm_type' => $candidate->osm_type,
                'osm_id' => $candidate->osm_id,
                'wikidata_id' => $candidate->wikidata_id ?? ($candidate->osm_tags['wikidata'] ?? null),
                'geonames_id' => $candidate->geonames_id,
                'official_source_id' => null,
                'normalized_url' => $this->normalizeUrl($candidate->website),
            ];
        }

        $names = array_filter(array_merge([$candidate['name'] ?? null, $candidate['canonical_name'] ?? null, $candidate['local_name'] ?? null], $candidate['aliases'] ?? []));

        return [
            'entity_kind' => $candidate['entity_kind'] ?? 'attraction',
            'name' => $candidate['name'] ?? '',
            'aliases' => array_values(array_unique($names)),
            'destination_id' => $candidate['destination_id'] ?? null,
            'category_slug' => $candidate['category_slug'] ?? $candidate['place_type'] ?? null,
            'place_type' => $candidate['subcategory'] ?? $candidate['place_type'] ?? null,
            'latitude' => isset($candidate['latitude']) ? (float) $candidate['latitude'] : null,
            'longitude' => isset($candidate['longitude']) ? (float) $candidate['longitude'] : null,
            'osm_type' => $candidate['osm_type'] ?? null,
            'osm_id' => $candidate['osm_id'] ?? null,
            'wikidata_id' => $candidate['wikidata_id'] ?? null,
            'geonames_id' => $candidate['geonames_id'] ?? null,
            'official_source_id' => $candidate['official_source_id'] ?? null,
            'normalized_url' => $this->normalizeUrl($candidate['website'] ?? $candidate['official_website'] ?? null),
        ];
    }

    private function distanceMeters(array $a, array $b): ?float
    {
        if ($a['latitude'] === null || $a['longitude'] === null || $b['latitude'] === null || $b['longitude'] === null) {
            return null;
        }
        try {
            return Haversine::meters($a['latitude'], $a['longitude'], $b['latitude'], $b['longitude']);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    private function bestNameSimilarity(array $a, array $b): float
    {
        $best = 0.0;
        foreach ($a['aliases'] as $nameA) {
            if ($this->normalizer->isSyntheticFallbackName($nameA)) {
                continue;
            }
            foreach ($b['aliases'] as $nameB) {
                if ($this->normalizer->isSyntheticFallbackName($nameB)) {
                    continue;
                }
                $score = $this->normalizer->similarity($nameA, $nameB);
                if ($score > $best) {
                    $best = $score;
                }
            }
        }

        return round($best, 4);
    }

    private function categoriesCompatible(?string $catA, ?string $catB, ?string $typeA, ?string $typeB): ?bool
    {
        $groupA = $this->categoryGroup($catA) ?? $this->categoryGroup($typeA);
        $groupB = $this->categoryGroup($catB) ?? $this->categoryGroup($typeB);
        if ($groupA === null || $groupB === null) {
            return null;
        }

        return $groupA === $groupB;
    }

    private function categoryGroup(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $norm = strtolower(trim($value));
        foreach (self::CATEGORY_GROUPS as $group => $items) {
            if (in_array($norm, $items, true)) {
                return $group;
            }
        }
        if (in_array($norm, ['temple', 'shrine', 'monastery', 'stupa', 'museum', 'monument', 'palace', 'heritage_site', 'attraction', 'memorial', 'ruins'], true)) {
            return 'heritage_culture';
        }
        if (in_array($norm, ['viewpoint', 'peak', 'waterfall', 'lake', 'park', 'garden', 'cave_entrance'], true)) {
            return 'nature_scenic';
        }
        if (in_array($norm, ['restaurant', 'cafe', 'fast_food', 'food_court'], true)) {
            return 'food_drink';
        }
        if (in_array($norm, ['hotel', 'guest_house', 'hostel', 'resort', 'motel'], true)) {
            return 'lodging';
        }
        if (in_array($norm, ['hospital', 'clinic', 'pharmacy'], true)) {
            return 'health';
        }

        return $norm;
    }

    private function officialSourcesContradict(array $a, array $b): bool
    {
        if ($a['official_source_id'] !== null && $b['official_source_id'] !== null
            && strcasecmp($a['official_source_id'], $b['official_source_id']) !== 0) {
            return true;
        }
        if ($a['wikidata_id'] !== null && $b['wikidata_id'] !== null
            && strcasecmp($a['wikidata_id'], $b['wikidata_id']) !== 0) {
            return true;
        }
        if ($a['geonames_id'] !== null && $b['geonames_id'] !== null
            && (int) $a['geonames_id'] !== (int) $b['geonames_id']) {
            return true;
        }
        if ($a['normalized_url'] !== null && $b['normalized_url'] !== null
            && $a['normalized_url'] !== $b['normalized_url']) {
            return true;
        }

        return false;
    }

    private function hasSubfeatureDistinction(array $a, array $b): bool
    {
        $nameA = strtolower($this->normalizer->normalizeForComparison($a['name']));
        $nameB = strtolower($this->normalizer->normalizeForComparison($b['name']));
        $typeA = strtolower((string) $a['place_type']);
        $typeB = strtolower((string) $b['place_type']);

        $tokensA = $this->extractSubfeatureTags($nameA.' '.$typeA);
        $tokensB = $this->extractSubfeatureTags($nameB.' '.$typeB);

        if ($tokensA === [] && $tokensB === []) {
            return false;
        }

        sort($tokensA);
        sort($tokensB);

        // If one explicitly designates a viewpoint/gate/entrance/museum/trail and the other does not (or designates a different one)
        return $tokensA !== $tokensB;
    }

    private function extractSubfeatureTags(string $text): array
    {
        $matched = [];
        foreach (self::SUBFEATURE_KEYWORDS as $keyword) {
            if (preg_match('/\b'.preg_quote($keyword, '/').'\b/', $text)) {
                $matched[] = $keyword;
            }
        }

        return $matched;
    }

    private function normalizeUrl(?string $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }
        $parts = parse_url(trim($url));
        if (! is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $host = preg_replace('/^www\./i', '', strtolower($parts['host'])) ?? strtolower($parts['host']);
        $path = rtrim(strtolower($parts['path'] ?? ''), '/');

        return $host.$path;
    }
}
