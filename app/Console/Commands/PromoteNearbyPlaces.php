<?php

namespace App\Console\Commands;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\InterestTag;
use App\Models\Place;
use App\Models\User;
use App\Services\Geographic\GeographicCatalogService;
use App\Services\Geographic\SourcePlacePromotionService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Tops up destinations that have few attractions by promoting the most notable nearby
 * OpenStreetMap places. Promoted attractions stay unreviewed (`needs_review`), so the
 * itinerary generator only uses them as clearly labelled provisional stops.
 */
class PromoteNearbyPlaces extends Command
{
    protected $signature = 'catalog:promote-nearby
        {--min=8 : Target number of attractions per destination}
        {--radius=12 : Search radius around each destination centre, in km}
        {--destination=* : Limit to destination names or slugs}
        {--dry-run : Show the candidates without writing anything}';

    protected $description = 'Promote notable nearby OSM places into provisional attractions for destinations with few attractions';

    /** OSM subcategory => [attraction category slug, minimum notability score, interest tag weights]. */
    private const RULES = [
        'place_of_worship' => ['temples-and-religious-sites', 3, ['spiritual-pilgrimage' => 0.8, 'cultural-heritage' => 0.5]],
        'temple' => ['temples-and-religious-sites', 2, ['spiritual-pilgrimage' => 0.8, 'cultural-heritage' => 0.6]],
        'monastery' => ['temples-and-religious-sites', 2, ['spiritual-pilgrimage' => 0.7, 'himalayan-culture' => 0.7]],
        'shrine' => ['temples-and-religious-sites', 3, ['spiritual-pilgrimage' => 0.7]],
        'viewpoint' => ['viewpoints', 1, ['mountain-panoramas' => 0.9]],
        'museum' => ['museums', 0, ['history-and-museums' => 0.9, 'cultural-heritage' => 0.5]],
        'gallery' => ['museums', 1, ['history-and-museums' => 0.6]],
        'attraction' => ['heritage-and-monuments', 1, ['cultural-heritage' => 0.6]],
        'theme_park' => ['parks-and-gardens', 1, ['garden-design' => 0.5]],
        'zoo' => ['wildlife-and-conservation', 0, ['wildlife-and-safari' => 0.8]],
        'park' => ['parks-and-gardens', 2, ['garden-design' => 0.7]],
        'garden' => ['parks-and-gardens', 3, ['garden-design' => 0.7]],
        'nature_reserve' => ['wildlife-and-conservation', 1, ['wildlife-and-safari' => 0.7]],
        'monument' => ['heritage-and-monuments', 1, ['cultural-heritage' => 0.7, 'history-and-museums' => 0.5]],
        'memorial' => ['heritage-and-monuments', 2, ['cultural-heritage' => 0.6, 'history-and-museums' => 0.5]],
        'ruins' => ['heritage-and-monuments', 1, ['cultural-heritage' => 0.7, 'history-and-museums' => 0.6]],
        'castle' => ['palaces-and-cultural-squares', 1, ['cultural-heritage' => 0.8, 'architecture-woodcraft' => 0.6]],
        'fort' => ['heritage-and-monuments', 1, ['cultural-heritage' => 0.7, 'history-and-museums' => 0.6]],
        'durbar' => ['palaces-and-cultural-squares', 0, ['cultural-heritage' => 0.9, 'architecture-woodcraft' => 0.8]],
        'manor' => ['palaces-and-cultural-squares', 1, ['cultural-heritage' => 0.7]],
        'archaeological_site' => ['heritage-and-monuments', 1, ['cultural-heritage' => 0.7, 'history-and-museums' => 0.7]],
        'city_gate' => ['heritage-and-monuments', 2, ['cultural-heritage' => 0.6, 'architecture-woodcraft' => 0.5]],
        'heritage' => ['heritage-and-monuments', 1, ['cultural-heritage' => 0.7]],
        'cave_entrance' => ['lakes-and-natural-sites', 1, ['lakes-and-boating' => 0.4]],
        'water' => ['lakes-and-natural-sites', 4, ['lakes-and-boating' => 0.8]],
    ];

    /** Names that only describe the kind of place and say nothing about which one it is. */
    public const GENERIC_NAMES = [
        'mandir', 'temple', 'hindu temple', 'shiva mandir', 'shiv mandir', 'mandir temple', 'church', 'mosque', 'masjid',
        'madarsa', 'madarsha', 'madrasa', 'gumba', 'gompa', 'monastery', 'stupa', 'chaitya', 'shrine', 'park', 'garden',
        'viewpoint', 'view point', 'view tower', 'pond', 'pokhari', 'lake', 'tal', 'museum', 'memorial', 'statue',
        'janti ghar', 'thaan', 'than', 'devi than', 'devisthan', 'deuta', 'pati', 'chautari', 'mandir mandir',
    ];

    /** Words that mark a sightseeing place in Nepali/English OSM names. */
    private const SIGHTSEEING_NAME = '/\b(temple|mandir|mandira|gumba|gompa|monastery|stupa|chaitya|vihar|bihar|mahavihar|durbar|darbar|palace|darwar|fort|kot|gadhi|museum|sangrahalaya|gallery|lake|tal|taal|pokhari|daha|kunda?|waterfall|jharna|cave|gupha|gufa|view ?point|viewpoint|view tower|danda|dada|hill|park|garden|udyan|zoo|wildlife|national park|reserve|statue|memorial|smarak|ruins|ghat|dham|devi|bhagwati|bhagawati|mahadev|shiva?|kali|kalika|durga|ganesh|vishnu|narayan|ram|janaki|buddha|church|mosque|masjid)\b/i';

    /** Words that mark homes, businesses or road junctions mistakenly tagged as attractions. */
    public const BLOCKED_NAME = '/\b(pvt|ltd|limited|office|company|co\.|restaurant|hotel|resort|lodge|guest ?house|homestay|home|house|hous|residence|niwas|nivas|bhawan|griha|snooker|wedding|party|tower|ncell|ntc|bank|school|college|campus|hospital|clinic|pharmacy|store|shop|mart|travels?|tours?|chowk|chok|chock|chowck|khane paani|water supply|form|farm|krishi|hydro|hydroelectricity|dam|project|ground|stadium|bazar|bazaar|market|open ground|marg|road|ghar|cholk|sadak|street|highway)\b|^osm (node|way|relation) \d+$/i';

    private array $destinationCentres = [];

    public function handle(SourcePlacePromotionService $promoter, GeographicCatalogService $catalog): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $target = max(1, (int) $this->option('min'));
        $radius = max(1.0, min(50.0, (float) $this->option('radius')));

        $admin = User::where('role', 'admin')->where('is_active', true)->orderBy('id')->first();
        if ($admin === null && ! $dryRun) {
            $this->error('An active administrator account is required to record who promoted the places.');

            return self::FAILURE;
        }
        $categories = AttractionCategory::where('is_active', true)->get()->keyBy('slug');
        $tags = InterestTag::where('is_active', true)->get()->keyBy('slug');

        $destinations = Destination::where('is_active', true)->orderBy('name')->get();
        if ($filter = array_map('mb_strtolower', (array) $this->option('destination'))) {
            $destinations = $destinations->filter(fn ($d) => in_array(mb_strtolower($d->name), $filter, true) || in_array(mb_strtolower((string) $d->slug), $filter, true));
        }

        $this->destinationCentres = Destination::where('is_active', true)->get(['id', 'latitude', 'longitude'])
            ->map(fn ($d) => [$d->id, (float) $d->latitude, (float) $d->longitude])->all();
        $rows = [];
        $total = 0;
        foreach ($destinations as $destination) {
            $existing = Attraction::where('destination_id', $destination->id)->get(['id', 'name', 'latitude', 'longitude', 'osm_type', 'osm_id']);
            $usable = Attraction::where('destination_id', $destination->id)->where('is_active', true)->where('is_stale', false)
                ->whereNull('merged_into_attraction_id')
                ->whereIn('readiness_status', ['verified', 'published', 'imported', 'needs_review'])->count();
            $needed = $target - $usable;
            if ($needed <= 0) {
                continue;
            }

            $picked = $this->candidates($destination, $radius, $existing)->take($needed);
            foreach ($picked as $candidate) {
                /** @var Place $place */
                $place = $candidate['place'];
                [$categorySlug, , $weights] = self::RULES[$place->subcategory];
                $rows[] = [$destination->name, $candidate['name'], $place->subcategory, $candidate['score'], round($candidate['km'], 1).' km'];
                if ($dryRun || ! isset($categories[$categorySlug])) {
                    continue;
                }
                $attraction = $promoter->promote($place, [
                    'destination_id' => $destination->id,
                    'category_id' => $categories[$categorySlug]->id,
                    'name' => $candidate['name'],
                ], $admin);
                if ($attraction->verification_status === 'verified' || in_array($attraction->readiness_status, ['verified', 'published'], true)) {
                    continue;
                }
                $attraction->forceFill([
                    'readiness_status' => 'needs_review',
                    'verification_status' => 'needs_review',
                    'local_name' => $place->name_ne ?: ($place->name !== $candidate['name'] ? $place->name : null),
                    'wikidata_id' => $attraction->wikidata_id ?: ($place->osm_tags['wikidata'] ?? null),
                    'coordinate_notes' => sprintf('OpenStreetMap %s/%d, %.1f km from %s centre. Entrance not reviewed.', $place->osm_type, $place->osm_id, $candidate['km'], $destination->name),
                    // Kept below reviewed attractions (which typically score 60+) so they rank after them.
                    'quality_score' => min(55, 30 + $candidate['score'] * 3),
                ])->save();
                $sync = [];
                foreach ($weights as $slug => $weight) {
                    if (isset($tags[$slug])) {
                        $sync[$tags[$slug]->id] = ['weight' => $weight];
                    }
                }
                $attraction->tags()->syncWithoutDetaching($sync);
                $total++;
            }
        }

        $this->table(['Destination', 'Place', 'OSM type', 'Score', 'Distance'], $rows);
        if ($dryRun) {
            $this->info(count($rows).' candidate(s). Dry run: nothing was written.');
        } else {
            $catalog->invalidate();
            $this->info("Promoted {$total} place(s) into provisional attractions.");
        }

        return self::SUCCESS;
    }

    private function candidates(Destination $destination, float $radius, Collection $existing): Collection
    {
        $lat = (float) $destination->latitude;
        $lng = (float) $destination->longitude;
        $dLat = $radius / 111.0;
        $dLng = $radius / (111.0 * max(0.1, cos(deg2rad($lat))));
        $taken = $existing->map(fn ($a) => $this->normalize($a->name))->filter()->all();
        $chosen = [];

        return Place::query()
            ->whereIn('subcategory', array_keys(self::RULES))
            ->whereBetween('latitude', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('longitude', [$lng - $dLng, $lng + $dLng])
            ->whereNull('merged_into_place_id')->where('is_stale', false)
            ->whereNotNull('name')
            ->get()
            ->map(function (Place $place) use ($lat, $lng) {
                $name = trim((string) ($place->name_en ?: ($place->osm_tags['int_name'] ?? null) ?: $place->name));

                return ['place' => $place, 'name' => $name, 'score' => $this->score($place, $name),
                    'km' => $this->km($lat, $lng, (float) $place->latitude, (float) $place->longitude)];
            })
            ->filter(fn ($c) => $c['km'] <= $radius && $c['name'] !== ''
                && $c['score'] >= self::RULES[$c['place']->subcategory][1]
                && ! $this->isGeneric($c['name'])
                && ! preg_match(self::BLOCKED_NAME, $c['name'])
                && ($this->hasWiki($c['place']) || preg_match(self::SIGHTSEEING_NAME, $c['name']))
                && $this->nearestDestinationId($c['place']) === $destination->id
                && ($c['place']->subcategory !== 'water' || preg_match('/\b(lake|tal|taal|pokhari|daha|kund|kunda)\b/i', $c['name'])))
            ->reject(fn ($c) => $existing->contains(fn ($a) => ($a->osm_type === $c['place']->osm_type && (int) $a->osm_id === (int) $c['place']->osm_id)
                || $this->km((float) $a->latitude, (float) $a->longitude, (float) $c['place']->latitude, (float) $c['place']->longitude) < 0.1))
            ->sortBy([['score', 'desc'], ['km', 'asc']])
            ->filter(function ($c) use (&$chosen, $taken) {
                $key = $this->normalize($c['name']);
                if (in_array($key, $taken, true) || isset($chosen[$key])) {
                    return false;
                }

                return $chosen[$key] = true;
            })
            ->values();
    }

    private function hasWiki(Place $place): bool
    {
        $tags = $place->osm_tags ?? [];

        return isset($tags['wikidata']) || isset($tags['wikipedia']) || filled($place->wikidata_id);
    }

    private function nearestDestinationId(Place $place): ?int
    {
        $best = null;
        $bestKm = INF;
        foreach ($this->destinationCentres as [$id, $lat, $lng]) {
            $km = $this->km($lat, $lng, (float) $place->latitude, (float) $place->longitude);
            if ($km < $bestKm) {
                [$best, $bestKm] = [$id, $km];
            }
        }

        return $best;
    }

    private function score(Place $place, string $name): int
    {
        $tags = $place->osm_tags ?? [];
        $score = 0;
        $score += (isset($tags['wikidata']) || isset($tags['wikipedia']) || $place->wikidata_id) ? 6 : 0;
        $score += (($tags['tourism'] ?? null) === 'attraction' && $place->subcategory !== 'attraction') ? 2 : 0;
        $score += (isset($tags['heritage']) || isset($tags['historic'])) ? 2 : 0;
        $score += in_array($place->osm_type, ['way', 'relation'], true) ? 2 : 0;
        $score += ($place->name_en || isset($tags['int_name'])) ? 1 : 0;
        $score += $place->website ? 1 : 0;
        $score += filled($place->description) ? 1 : 0;
        $score += str_word_count(preg_replace('/[^\p{L}\s]/u', ' ', $name)) >= 2 ? 1 : 0;

        return $score;
    }

    private function isGeneric(string $name): bool
    {
        $key = $this->normalize($name);

        return $key === '' || mb_strlen($key) < 4 || in_array($key, self::GENERIC_NAMES, true)
            || ! preg_match('/[a-z]/', $key);
    }

    private function normalize(?string $name): string
    {
        $name = mb_strtolower((string) $name);
        $name = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name);

        return trim(preg_replace('/\s+/', ' ', $name));
    }

    private function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
