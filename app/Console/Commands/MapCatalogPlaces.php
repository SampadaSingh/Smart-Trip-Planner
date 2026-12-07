<?php

namespace App\Console\Commands;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\InterestTag;
use App\Models\Place;
use App\Services\Geographic\GeographicCatalogService;
use App\Services\Geographic\NepalBoundaryValidator;
use App\Services\Geographic\PlaceNameNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Maps the whole imported OpenStreetMap place catalog onto planner records in one pass:
 *  - OSM cities and towns (and optionally villages) become destinations.
 *  - Named sightseeing places become attractions linked to their nearest destination.
 *  - Services (restaurants, lodging, banks, shops, health, transport) stay map-only places.
 *
 * Everything created here is marked `imported` (not verified). The itinerary generator schedules
 * such attractions as provisional stops with stated assumptions, so no manual review is required
 * before they can be used, but they are never presented as administrator-verified facts.
 */
class MapCatalogPlaces extends Command
{
    protected $signature = 'catalog:map-places
        {--with-villages : Also turn named OSM villages into destinations (thousands of entries)}
        {--destinations-only : Map destinations without changing the attraction catalog}
        {--max-km=50 : Skip attractions farther than this from every destination}
        {--cleanup : Archive duplicate and non-sightseeing imported attractions and re-score imported names}
        {--dry-run : Report counts without writing anything}';

    protected $description = 'Create destinations and provisional attractions from every suitable imported OSM place';

    /** New attraction categories needed for OSM place types the reviewed catalog does not cover yet. */
    private const NEW_CATEGORIES = [
        'mountains-and-glaciers' => 'Mountains & glaciers',
        'trekking-and-camps' => 'Trekking & camps',
        'tourist-attractions' => 'Tourist attractions',
    ];

    /**
     * place category slug => subcategory => [attraction category slug, visit minutes, indoor/outdoor, interest tag weights].
     * Subcategories not listed (guideposts, boundary stones, rivers...) are not stops worth visiting.
     */
    private const RULES = [
        'nature' => [
            'water' => ['lakes-and-natural-sites', 90, 'outdoor', ['lakes-and-boating' => 0.8]],
            'spring' => ['lakes-and-natural-sites', 60, 'outdoor', ['lakes-and-boating' => 0.5]],
            'peak' => ['mountains-and-glaciers', 120, 'outdoor', ['mountain-panoramas' => 0.9, 'mountaineering-history' => 0.4]],
            'glacier' => ['mountains-and-glaciers', 180, 'outdoor', ['mountain-panoramas' => 0.8, 'mountaineering-history' => 0.4]],
            'beach' => ['lakes-and-natural-sites', 90, 'outdoor', ['lakes-and-boating' => 0.6]],
            'cave_entrance' => ['lakes-and-natural-sites', 60, 'outdoor', ['lakes-and-boating' => 0.5]],
        ],
        'religious' => [
            'place_of_worship' => ['temples-and-religious-sites', 45, 'mixed', ['spiritual-pilgrimage' => 0.8, 'cultural-heritage' => 0.5]],
            'temple' => ['temples-and-religious-sites', 45, 'mixed', ['spiritual-pilgrimage' => 0.8, 'cultural-heritage' => 0.6]],
            'monastery' => ['temples-and-religious-sites', 60, 'mixed', ['spiritual-pilgrimage' => 0.7, 'himalayan-culture' => 0.7]],
            'shrine' => ['temples-and-religious-sites', 30, 'outdoor', ['spiritual-pilgrimage' => 0.7]],
        ],
        'parks' => [
            'garden' => ['parks-and-gardens', 60, 'outdoor', ['garden-design' => 0.7]],
            'park' => ['parks-and-gardens', 60, 'outdoor', ['garden-design' => 0.7]],
            'nature_reserve' => ['wildlife-and-conservation', 240, 'outdoor', ['wildlife-and-safari' => 0.8]],
        ],
        'trekking' => [
            'yes' => ['trekking-and-camps', 120, 'outdoor', ['mountain-panoramas' => 0.7, 'himalayan-culture' => 0.4]],
            'camp_site' => ['trekking-and-camps', 120, 'outdoor', ['mountain-panoramas' => 0.6]],
            'saddle' => ['trekking-and-camps', 90, 'outdoor', ['mountain-panoramas' => 0.8]],
            'alpine_hut' => ['trekking-and-camps', 60, 'outdoor', ['mountain-panoramas' => 0.6, 'himalayan-culture' => 0.4]],
            'wilderness_hut' => ['trekking-and-camps', 60, 'outdoor', ['mountain-panoramas' => 0.5]],
            'trailhead' => ['trekking-and-camps', 30, 'outdoor', ['mountain-panoramas' => 0.5]],
        ],
        'historic' => [
            'wayside_shrine' => ['temples-and-religious-sites', 20, 'outdoor', ['spiritual-pilgrimage' => 0.6, 'cultural-heritage' => 0.4]],
            'monument' => ['heritage-and-monuments', 45, 'outdoor', ['cultural-heritage' => 0.7, 'history-and-museums' => 0.5]],
            'memorial' => ['heritage-and-monuments', 30, 'outdoor', ['cultural-heritage' => 0.6, 'history-and-museums' => 0.5]],
            'ruins' => ['heritage-and-monuments', 60, 'outdoor', ['cultural-heritage' => 0.7, 'history-and-museums' => 0.6]],
            'castle' => ['palaces-and-cultural-squares', 90, 'mixed', ['cultural-heritage' => 0.8, 'architecture-woodcraft' => 0.6]],
            'stone_tap' => ['heritage-and-monuments', 20, 'outdoor', ['cultural-heritage' => 0.6, 'architecture-woodcraft' => 0.5]],
            'city_gate' => ['heritage-and-monuments', 20, 'outdoor', ['cultural-heritage' => 0.6, 'architecture-woodcraft' => 0.5]],
            'archaeological_site' => ['heritage-and-monuments', 90, 'outdoor', ['cultural-heritage' => 0.7, 'history-and-museums' => 0.7]],
            'yes' => ['heritage-and-monuments', 45, 'mixed', ['cultural-heritage' => 0.6]],
            'manor' => ['palaces-and-cultural-squares', 60, 'mixed', ['cultural-heritage' => 0.7]],
            'building' => ['heritage-and-monuments', 45, 'mixed', ['cultural-heritage' => 0.6, 'architecture-woodcraft' => 0.5]],
            'fort' => ['heritage-and-monuments', 90, 'outdoor', ['cultural-heritage' => 0.7, 'history-and-museums' => 0.6]],
            'monastery' => ['temples-and-religious-sites', 60, 'mixed', ['spiritual-pilgrimage' => 0.7, 'himalayan-culture' => 0.7]],
        ],
        'viewpoints' => [
            'viewpoint' => ['viewpoints', 60, 'outdoor', ['mountain-panoramas' => 0.9]],
        ],
        'attractions' => [
            'attraction' => ['tourist-attractions', 60, 'mixed', ['cultural-heritage' => 0.5]],
            'theme_park' => ['parks-and-gardens', 180, 'outdoor', ['garden-design' => 0.5]],
            'zoo' => ['wildlife-and-conservation', 150, 'outdoor', ['wildlife-and-safari' => 0.8]],
        ],
        'museums' => [
            'museum' => ['museums', 90, 'indoor', ['history-and-museums' => 0.9, 'cultural-heritage' => 0.5]],
            'gallery' => ['museums', 60, 'indoor', ['history-and-museums' => 0.6]],
        ],
    ];

    /** OSM water bodies that are visitable (rivers, canals and fish ponds are not stops). */
    private const VISITABLE_WATER = ['lake', 'pond', 'reservoir', 'glacial_lake', 'lake;pond', 'basin'];

    /** Names that mark farms, fisheries or utilities that OSM tags as natural features. */
    private const NON_SIGHT_NAME = '/\b(fish|machha|machhapalan|farming|agricultur\w*|multipurpose|multiprupose|irrigation|canal|kulo|wetland|plan|drinking|tank|treatment)\b/i';

    /** Organisations, clubs and offices that OSM sometimes tags as attractions or places of worship. */
    private const ORGANISATION_NAME = '/\b(developers?|fellowship|mandali|mandhali|association|samiti|sangh|club|foundation|organi[sz]ation|ngo|society|committee|corner|enterprises?|consult\w*|udhyog|udyog|uthan|utthan|kendra|cent(er|re)|institute|academy|cooperative|sahakari)\b|उत्थान|समिति|संघ|केन्द्र/iu';

    /** Words that make a name a real sight even when it also contains an organisation word ("Tharu Museum and Information Foundation"). */
    private const SIGHT_WORD = '/\b(mandir|mandira|temple|than|thaan|monastery|gumba|gompa|bihar|vihar|stupa|chaitya|museum|planetarium|heritage|base ?camp|park|garden|meditation|vipassana|buddhist|durbar|palace|fort|lake|tal|cave|view ?point)\b/i';

    /** Common deity names: "Shiva Mandir" exists in every town, so such names rank below distinctive ones. */
    private const COMMON_TEMPLE_NAME = '/^(shree |shri |sri )?(shiva?|mahadev|ganesh|hanuman|krishna|radha ?krishna|ram|ram janaki|durga|nawa ?durga|nava ?durga|kali|kalika|saraswati|laxmi|lakshmi|laxmi narayan|bhagwati|bhagawati|devi|ban ?devi|pashupati|vishnu|narayan|bhimsen|bhairab|bhairav|sai|buddha|gaurishankar|gaurishanker)( panchayan| panchyam)? (mandir|madir|temple|than|thaan|mandira)$/i';

    private array $destinations = [];

    public function handle(PlaceNameNormalizer $names, NepalBoundaryValidator $boundary, GeographicCatalogService $catalog): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $maxKm = max(1.0, (float) $this->option('max-km'));
        if ($this->option('cleanup')) {
            $this->cleanup($names, $dryRun);
            if (! $dryRun) {
                $catalog->invalidate();
            }

            return self::SUCCESS;
        }

        $this->info('Step 1/2: destinations from OSM cities and towns'.($this->option('with-villages') ? ' and villages' : ''));
        $createdDestinations = $this->mapDestinations($names, $boundary, $dryRun);
        if ($this->option('destinations-only')) {
            if (! $dryRun) {
                $catalog->invalidate();
            }

            return self::SUCCESS;
        }

        $this->info('Step 2/2: attractions from sightseeing places');
        $categories = $dryRun ? collect() : $this->ensureCategories();
        $tags = InterestTag::where('is_active', true)->pluck('id', 'slug');
        $this->destinations = Destination::where('is_active', true)->whereNotNull('latitude')->whereNotNull('longitude')
            ->get(['id', 'name', 'latitude', 'longitude'])
            ->map(fn ($d) => [$d->id, $d->name, (float) $d->latitude, (float) $d->longitude])->all();
        if ($dryRun && $createdDestinations) {
            $this->warn('Dry run: attractions are matched only to existing destinations, so distances are larger than in a real run.');
        }

        $taken = Attraction::whereNotNull('osm_id')->get(['osm_type', 'osm_id'])
            ->mapWithKeys(fn ($a) => [$a->osm_type.':'.$a->osm_id => true])->all();
        $categoryIds = DB::table('place_categories')->whereIn('slug', array_keys(self::RULES))->pluck('slug', 'id');
        $stats = ['created' => 0, 'already_linked' => 0, 'unnamed_or_generic' => 0, 'not_a_sight' => 0, 'too_far' => 0, 'outside_nepal' => 0];
        $byCategory = [];
        $seenNames = [];
        // Places already imported under another destination (e.g. before villages existed).
        $nearbyNames = [];
        foreach (Attraction::whereNotNull('normalized_name')->get(['normalized_name', 'latitude', 'longitude']) as $existing) {
            $nearbyNames[$existing->normalized_name][] = [(float) $existing->latitude, (float) $existing->longitude];
        }
        $now = now();

        Place::query()->whereIn('place_category_id', $categoryIds->keys())
            ->whereNull('merged_into_place_id')->where('is_stale', false)
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use (&$stats, &$byCategory, &$seenNames, &$taken, &$nearbyNames, $categoryIds, $categories, $tags, $names, $boundary, $maxKm, $dryRun, $now) {
                $rows = [];
                $tagRows = [];
                foreach ($chunk as $place) {
                    $group = $categoryIds[$place->place_category_id];
                    $rule = self::RULES[$group][$place->subcategory] ?? null;
                    $key = $place->osm_type.':'.$place->osm_id;
                    if (isset($taken[$key])) {
                        $stats['already_linked']++;

                        continue;
                    }
                    if ($rule === null || ! $this->isSight($place)) {
                        $stats['not_a_sight']++;

                        continue;
                    }
                    $label = $this->label($place, $names);
                    if ($label === null) {
                        $stats['unnamed_or_generic']++;

                        continue;
                    }
                    if (! $boundary->isWithinNepal((float) $place->latitude, (float) $place->longitude)) {
                        $stats['outside_nepal']++;

                        continue;
                    }
                    [$destinationId, $destinationName, $km] = $this->nearest((float) $place->latitude, (float) $place->longitude);
                    if ($destinationId === null || $km > $maxKm) {
                        $stats['too_far']++;

                        continue;
                    }
                    // Many OSM places share a name inside one town ("Shiva Mandir"); keep the first, notable one.
                    $nameKey = $destinationId.'|'.$names->normalizeForComparison($label);
                    if (isset($seenNames[$nameKey])) {
                        $stats['unnamed_or_generic']++;

                        continue;
                    }
                    $normalized = $names->normalizeForComparison($label);
                    if (collect($nearbyNames[$normalized] ?? [])->contains(fn ($c) => $this->km($c[0], $c[1], (float) $place->latitude, (float) $place->longitude) < 1.5)) {
                        $stats['unnamed_or_generic']++;

                        continue;
                    }
                    $nearbyNames[$normalized][] = [(float) $place->latitude, (float) $place->longitude];
                    $seenNames[$nameKey] = true;
                    $taken[$key] = true;
                    [$categorySlug, $minutes, $environment, $weights] = $rule;
                    $byCategory[$categorySlug] = ($byCategory[$categorySlug] ?? 0) + 1;
                    $stats['created']++;
                    if ($dryRun) {
                        continue;
                    }

                    $osm = $place->osm_tags ?? [];
                    $wikidata = $place->wikidata_id ?: ($osm['wikidata'] ?? null);
                    $rows[] = [
                        'destination_id' => $destinationId,
                        'category_id' => $categories[$categorySlug],
                        'name' => mb_substr($label, 0, 255),
                        'canonical_name' => mb_substr($names->canonicalName($label), 0, 255),
                        'normalized_name' => mb_substr($names->normalizeForComparison($label), 0, 255),
                        'local_name' => $place->name_ne ?: ($place->name !== $label ? $place->name : null),
                        'slug' => mb_substr(Str::slug($names->normalizeForComparison($label)) ?: 'place', 0, 150).'-'.$place->osm_type.'-'.$place->osm_id,
                        'place_type' => 'attraction',
                        'subcategory' => $place->subcategory,
                        'description' => $place->description,
                        'address' => $place->address,
                        'latitude' => $place->latitude,
                        'longitude' => $place->longitude,
                        'coordinate_source' => $place->coordinate_source ?: 'osm',
                        'coordinate_notes' => sprintf('OpenStreetMap %s/%d, %.1f km from %s centre.', $place->osm_type, $place->osm_id, $km, $destinationName),
                        'estimated_visit_minutes' => $minutes,
                        'duration_source_notes' => 'Typical visit length for this kind of place (automatic estimate).',
                        'indoor_outdoor' => $environment,
                        'opening_hours' => $place->opening_hours,
                        'website' => $place->website && mb_strlen($place->website) <= 1000 && preg_match('#^https?://#i', $place->website) ? $place->website : null,
                        'phone' => $place->phone ? mb_substr($place->phone, 0, 50) : null,
                        'wikidata_id' => $wikidata ? mb_substr($wikidata, 0, 32) : null,
                        'wikipedia' => isset($osm['wikipedia']) ? mb_substr($osm['wikipedia'], 0, 255) : null,
                        'osm_type' => $place->osm_type,
                        'osm_id' => $place->osm_id,
                        'osm_tags' => json_encode($osm),
                        'osm_snapshot' => json_encode(['source_place_id' => $place->id, 'name' => $place->name, 'osm_version' => $place->osm_version]),
                        'source_provider' => 'osm',
                        'data_source' => 'osm',
                        'source_name' => 'OpenStreetMap',
                        'source_url' => 'https://www.openstreetmap.org/'.$place->osm_type.'/'.$place->osm_id,
                        'source_license' => 'ODbL-1.0',
                        'last_synced_at' => $place->last_synced_at,
                        'first_seen_at' => $now,
                        'last_seen_at' => $now,
                        'verification_status' => 'unverified',
                        'readiness_status' => 'imported',
                        'is_active' => true,
                        'is_stale' => false,
                        'quality_score' => $this->quality($place->osm_type, $osm, $wikidata, (bool) ($place->name_en || isset($osm['name:en']) || isset($osm['int_name'])),
                            (bool) $place->website, filled($place->description), $label),
                        'confidence_score' => $wikidata ? 0.8 : 0.5,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    foreach ($weights as $slug => $weight) {
                        if (isset($tags[$slug])) {
                            $tagRows[$key][$tags[$slug]] = $weight;
                        }
                    }
                }
                if ($rows) {
                    DB::transaction(function () use ($rows, $tagRows) {
                        DB::table('attractions')->insertOrIgnore($rows);
                        $ids = DB::table('attractions')->whereIn('osm_id', array_column($rows, 'osm_id'))
                            ->get(['id', 'osm_type', 'osm_id']);
                        $pivot = [];
                        foreach ($ids as $row) {
                            foreach ($tagRows[$row->osm_type.':'.$row->osm_id] ?? [] as $tagId => $weight) {
                                $pivot[] = ['attraction_id' => $row->id, 'tag_id' => $tagId, 'weight' => $weight];
                            }
                        }
                        if ($pivot) {
                            DB::table('attraction_tags')->insertOrIgnore($pivot);
                        }
                    });
                }
                $this->output->write('.');
            });
        $this->newLine();

        $this->table(['Attraction category', 'New attractions'], collect($byCategory)->sortDesc()->map(fn ($n, $slug) => [$slug, $n])->values()->all());
        $this->table(['Outcome', 'Places'], collect($stats)->map(fn ($n, $k) => [str_replace('_', ' ', $k), $n])->values()->all());
        $this->line('Services (restaurants, cafés, lodging, banks, shops, healthcare, transport) remain map places and are not itinerary stops.');

        if ($dryRun) {
            $this->info('Dry run: nothing was written.');
        } else {
            $catalog->invalidate();
            $this->info("Created {$createdDestinations} destination(s) and {$stats['created']} provisional attraction(s).");
        }

        return self::SUCCESS;
    }

    private function mapDestinations(PlaceNameNormalizer $names, NepalBoundaryValidator $boundary, bool $dryRun): int
    {
        $types = $this->option('with-villages') ? ['city', 'town', 'village'] : ['city', 'town'];
        $existing = Destination::get(['id', 'name', 'destination_type', 'osm_type', 'osm_id', 'latitude', 'longitude']);
        $byOsm = $existing->filter(fn ($d) => $d->osm_id)->mapWithKeys(fn ($d) => [$d->osm_type.':'.$d->osm_id => true])->all();
        $byName = [];
        $towns = [];
        foreach ($existing as $d) {
            $byName[$names->normalizeForComparison($d->name)][] = [(float) $d->latitude, (float) $d->longitude];
            if (in_array($d->destination_type, ['city', 'town'], true)) {
                $towns[] = [$d->id, (float) $d->latitude, (float) $d->longitude];
            }
        }
        $created = 0;
        $skipped = 0;

        $localities = Place::query()->whereIn('subcategory', $types)
            ->whereIn('place_category_id', DB::table('place_categories')->whereIn('slug', ['cities', 'villages'])->pluck('id'))
            ->whereNull('merged_into_place_id')->where('is_stale', false)
            // Bigger places first, so a town keeps its name when a village nearby shares it.
            ->orderBy('id')->get()
            ->sortBy(fn ($p) => [array_search($p->subcategory, ['city', 'town', 'village'], true), $p->id])->values();

        foreach ($localities as $place) {
            $label = $this->label($place, $names, false);
            if ($label === null || isset($byOsm[$place->osm_type.':'.$place->osm_id])
                || ! $boundary->isWithinNepal((float) $place->latitude, (float) $place->longitude)) {
                $skipped++;

                continue;
            }
            $key = $names->normalizeForComparison($label);
            // The same locality may exist from the reviewed seed under a different OSM element.
            $duplicate = collect($byName[$key] ?? [])
                ->contains(fn ($c) => $this->km($c[0], $c[1], (float) $place->latitude, (float) $place->longitude) < 15);
            if ($duplicate) {
                $skipped++;

                continue;
            }
            $created++;
            $byOsm[$place->osm_type.':'.$place->osm_id] = true;
            $byName[$key][] = [(float) $place->latitude, (float) $place->longitude];
            if ($dryRun) {
                continue;
            }
            $osm = $place->osm_tags ?? [];
            // A village is labelled by its nearest city or town ("Ghandruk, near Pokhara") because many share names.
            $parentId = null;
            if ($place->subcategory === 'village') {
                $bestKm = INF;
                foreach ($towns as [$townId, $lat, $lng]) {
                    $km = $this->km($lat, $lng, (float) $place->latitude, (float) $place->longitude);
                    if ($km < $bestKm) {
                        [$parentId, $bestKm] = [$townId, $km];
                    }
                }
            }
            $destination = Destination::create([
                'parent_id' => $parentId,
                'name' => mb_substr($label, 0, 150),
                'canonical_name' => mb_substr($names->canonicalName($label), 0, 150),
                'slug' => mb_substr(Str::slug($key) ?: 'place', 0, 90).'-'.$place->osm_type.'-'.$place->osm_id,
                'destination_type' => $place->subcategory,
                'country_code' => 'NP',
                'latitude' => $place->latitude,
                'longitude' => $place->longitude,
                'osm_type' => $place->osm_type,
                'osm_id' => $place->osm_id,
                'wikidata_id' => $place->wikidata_id ?: ($osm['wikidata'] ?? null),
                'data_source' => 'osm',
                'source_license' => 'ODbL-1.0',
                'source_url' => 'https://www.openstreetmap.org/'.$place->osm_type.'/'.$place->osm_id,
                'verification_source' => 'OpenStreetMap (automatic import)',
                'first_seen_at' => now(),
                'last_seen_at' => now(),
                'is_active' => true,
                'status' => 'active',
                'readiness_status' => 'imported',
            ]);
            if (in_array($destination->destination_type, ['city', 'town'], true)) {
                $towns[] = [$destination->id, (float) $destination->latitude, (float) $destination->longitude];
            }
        }
        $this->line("  {$created} new destination(s), {$skipped} skipped (already present, unnamed or outside Nepal).");

        return $created;
    }

    private function ensureCategories()
    {
        foreach (self::NEW_CATEGORIES as $slug => $name) {
            AttractionCategory::firstOrCreate(['slug' => $slug], ['name' => $name, 'is_active' => true]);
        }

        return AttractionCategory::pluck('id', 'slug');
    }

    /** Readable name for a place, or null when it has none or only says what kind of place it is. */
    private function label(Place $place, PlaceNameNormalizer $names, bool $rejectGeneric = true): ?string
    {
        $osm = $place->osm_tags ?? [];
        foreach ([$place->name_en, $osm['name:en'] ?? null, $osm['int_name'] ?? null, $place->name] as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate === '' || $names->isSyntheticFallbackName($candidate) || preg_match('/^osm (node|way|relation) \d+$/i', $candidate)) {
                continue;
            }
            // Skip names written only in scripts other than Latin or Devanagari (e.g. Tibetan-border lakes in Chinese).
            if (! preg_match('/[A-Za-z]/', $candidate) && ! $names->containsDevanagari($candidate)) {
                continue;
            }
            $key = $names->normalizeForComparison($candidate);
            if ($rejectGeneric && (mb_strlen($key) < 4 || in_array($key, PromoteNearbyPlaces::GENERIC_NAMES, true)
                || preg_match(PromoteNearbyPlaces::BLOCKED_NAME, $key))) {
                return null;
            }

            return mb_substr($names->canonicalName($candidate), 0, 255);
        }

        return null;
    }

    private function isSight(Place $place): bool
    {
        $osm = $place->osm_tags ?? [];
        $name = (string) ($place->name_en ?: $place->name);
        $wiki = isset($osm['wikidata']) || isset($osm['wikipedia']) || filled($place->wikidata_id);
        if (preg_match(self::NON_SIGHT_NAME, $name) || $this->isOrganisation($name.' '.$place->name)) {
            return false;
        }

        return match ($place->subcategory) {
            'water' => in_array($osm['water'] ?? ($osm['natural'] ?? null), self::VISITABLE_WATER, true)
                || ($wiki && ! preg_match('/\b(khola|nadi|river|stream)\b/i', $name)),
            // Most named springs are village water sources; only hot springs and sacred ponds are sights.
            'spring' => $wiki || preg_match('/\b(hot|tatopani|tato pani|kunda?|dhara|tirtha)\b/i', $name),
            default => true,
        };
    }

    /** 0–55, kept below reviewed attractions (typically 60+) so they always rank first. */
    private function quality(string $osmType, array $osm, ?string $wikidata, bool $english, bool $website, bool $description, string $label): float
    {
        $score = 25;
        $score += (isset($osm['wikidata']) || isset($osm['wikipedia']) || $wikidata) ? 15 : 0;
        $score += (isset($osm['heritage']) || ($osm['tourism'] ?? null) === 'attraction') ? 5 : 0;
        $score += in_array($osmType, ['way', 'relation'], true) ? 4 : 0;
        $score += $english ? 3 : 0;
        $score += $website ? 2 : 0;
        $score += $description ? 1 : 0;
        // Untidy or generic names are usually minor local spots; keep them behind distinctive places.
        $latin = preg_match('/[A-Za-z]/', $label) === 1;
        $score -= $latin && $label === mb_strtolower($label) ? 10 : 0;
        $score -= str_contains($label, ',') ? 6 : 0;
        $score -= ! $latin ? 6 : 0;
        $score -= preg_match(self::COMMON_TEMPLE_NAME, trim((string) preg_replace('/\s*\(.*\)\s*/u', ' ', $label))) ? 8 : 0;

        return (float) max(5, min(55, $score));
    }

    private function isOrganisation(string $text): bool
    {
        return preg_match(self::ORGANISATION_NAME, $text) === 1 && preg_match(self::SIGHT_WORD, $text) !== 1;
    }

    private function cleanup(PlaceNameNormalizer $names, bool $dryRun): void
    {
        // Undo earlier automatic archiving that the current rules no longer support.
        foreach (Attraction::where('stale_reason', 'Automatic cleanup: not a sightseeing place.')->get(['id', 'name', 'local_name']) as $attraction) {
            if (! $this->isOrganisation($attraction->name.' '.$attraction->local_name) && ! preg_match(self::NON_SIGHT_NAME, $attraction->name) && ! $dryRun) {
                DB::table('attractions')->where('id', $attraction->id)->update(['readiness_status' => 'imported', 'is_active' => true, 'stale_reason' => null, 'updated_at' => now()]);
            }
        }

        $imported = fn () => Attraction::query()->where('source_provider', 'osm')->where('readiness_status', 'imported')
            ->whereNull('merged_into_attraction_id');
        $archived = $merged = $rescored = 0;

        // 1. Organisations, offices and farms that slipped in as attractions.
        foreach ($imported()->get(['id', 'name', 'local_name']) as $attraction) {
            if ($this->isOrganisation($attraction->name.' '.$attraction->local_name) || preg_match(self::NON_SIGHT_NAME, $attraction->name)) {
                $archived++;
                if (! $dryRun) {
                    DB::table('attractions')->where('id', $attraction->id)->update(['readiness_status' => 'archived', 'is_active' => false,
                        'stale_reason' => 'Automatic cleanup: not a sightseeing place.', 'updated_at' => now()]);
                }
            }
        }

        // 2. The same place imported twice (same name within 1.5 km): keep the reviewed or best one.
        $groups = Attraction::query()->where('is_active', true)->whereNull('merged_into_attraction_id')->whereNotNull('normalized_name')
            ->get(['id', 'normalized_name', 'latitude', 'longitude', 'readiness_status', 'quality_score', 'source_provider'])
            ->groupBy('normalized_name')->filter(fn ($group) => $group->count() > 1);
        foreach ($groups as $group) {
            $group = $group->sortBy(fn ($a) => [in_array($a->readiness_status, ['verified', 'published'], true) ? 0 : 1, -(float) $a->quality_score, $a->id])->values();
            $kept = [];
            foreach ($group as $attraction) {
                $twin = collect($kept)->first(fn ($k) => $this->km((float) $k->latitude, (float) $k->longitude, (float) $attraction->latitude, (float) $attraction->longitude) < 1.5);
                if ($twin === null || $attraction->readiness_status !== 'imported' || $attraction->source_provider !== 'osm') {
                    $kept[] = $attraction;

                    continue;
                }
                $merged++;
                if (! $dryRun) {
                    DB::table('attractions')->where('id', $attraction->id)->update(['merged_into_attraction_id' => $twin->id,
                        'readiness_status' => 'archived', 'is_active' => false, 'stale_reason' => 'Automatic cleanup: duplicate of #'.$twin->id.'.', 'updated_at' => now()]);
                }
            }
        }

        // 3. Re-score imported names with the current rules.
        foreach ($imported()->where('is_active', true)->get(['id', 'name', 'osm_type', 'osm_tags', 'wikidata_id', 'website', 'description', 'quality_score']) as $attraction) {
            $osm = $attraction->osm_tags ?? [];
            $score = $this->quality((string) $attraction->osm_type, $osm, $attraction->wikidata_id,
                isset($osm['name:en']) || isset($osm['int_name']) || preg_match('/[A-Za-z]/', (string) ($osm['name'] ?? '')) === 1,
                filled($attraction->website), filled($attraction->description), (string) $attraction->name);
            if (abs($score - (float) $attraction->quality_score) > 0.001) {
                $rescored++;
                if (! $dryRun) {
                    DB::table('attractions')->where('id', $attraction->id)->update(['quality_score' => $score]);
                }
            }
        }

        $this->table(['Cleanup', 'Attractions'], [['archived (not a sight)', $archived], ['merged duplicates', $merged], ['re-scored', $rescored]]);
        $this->info($dryRun ? 'Dry run: nothing was written.' : 'Cleanup complete.');
    }

    private function nearest(float $lat, float $lng): array
    {
        $best = [null, null, INF];
        foreach ($this->destinations as [$id, $name, $dLat, $dLng]) {
            if (abs($dLat - $lat) > 1.0 || abs($dLng - $lng) > 1.2) {
                continue;
            }
            $km = $this->km($dLat, $dLng, $lat, $lng);
            if ($km < $best[2]) {
                $best = [$id, $name, $km];
            }
        }

        return $best;
    }

    private function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
