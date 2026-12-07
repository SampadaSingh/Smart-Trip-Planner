<?php

namespace App\Console\Commands;

use App\Models\Attraction;
use App\Models\Destination;
use App\Models\Place;
use App\Models\TrekkingRoute;
use App\Services\Geographic\GeographicException;
use App\Services\Geographic\PlaceNameNormalizer;
use App\Services\Geographic\RoutingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Imports trekking and hiking routes from database/data/nepal_treks.php.
 *
 * Each stop is matched to the nearest imported place with the same name (destination, OSM place or
 * attraction) so map points use OpenStreetMap coordinates. Walking stages get their path from the walking
 * router once and the path is stored; a path that wanders more than 3x the straight-line distance is
 * rejected, as is one shorter than the straight line or whose ends snap more than 1.5 km away from the
 * stops; such stages are shown as a labelled straight-line estimate instead.
 */
class ImportTrekRoutes extends Command
{
    protected $signature = 'catalog:import-treks
        {--only=* : Limit to route slugs}
        {--no-geometry : Skip router requests and store straight lines only}
        {--geometry-only : Refresh paths on existing stages without replacing routes or stage records}
        {--file= : Alternative data file (PHP array)}';

    protected $description = 'Import Nepal trekking and hiking routes with stages and walking paths';

    private const MATCH_RADIUS_KM = 15;

    private const MAX_DETOUR = 3.0;

    private const MAX_LINE_POINTS = 800;

    private const MAX_SNAP_KM = 1.5;

    public function handle(PlaceNameNormalizer $names, RoutingService $routing): int
    {
        $file = $this->option('file') ?: database_path('data/nepal_treks.php');
        $routes = require $file;
        if ($only = (array) $this->option('only')) {
            $routes = array_values(array_filter($routes, fn ($route) => in_array($route['slug'], $only, true)));
        }
        $rows = [];
        foreach ($routes as $data) {
            $stops = [];
            $matched = 0;
            foreach ($data['stops'] as $name => [$lat, $lng, $aliases]) {
                $stops[$name] = $this->resolve($names, $name, $aliases, (float) $lat, (float) $lng);
                $matched += $stops[$name]['matched'] ? 1 : 0;
            }
            $route = $this->option('geometry-only') ? TrekkingRoute::where('slug', $data['slug'])->first() : DB::transaction(function () use ($data, $stops) {
                $route = TrekkingRoute::updateOrCreate(['slug' => $data['slug']], [
                    'name' => $data['name'], 'route_type' => $data['type'], 'region' => $data['region'],
                    'destination_id' => Destination::where('is_active', true)->where('name', $data['destination'])
                        ->orderByRaw("CASE destination_type WHEN 'city' THEN 0 WHEN 'town' THEN 1 ELSE 2 END")->value('id'),
                    'description' => $data['description'], 'difficulty' => $data['difficulty'],
                    'season_notes' => $data['season'], 'permit_notes' => $data['permits'], 'access_notes' => $data['access'],
                    'start_name' => $data['stages'][0][1], 'end_name' => end($data['stages'])[2],
                    'typical_days' => max(array_column($data['stages'], 0)),
                    'max_altitude_m' => max(array_map(fn ($s) => max((int) $s[4], (int) $s[5]), $data['stages'])) ?: null,
                    'source_name' => 'Typical published itinerary (unverified); stop positions from OpenStreetMap',
                    'readiness_status' => 'imported', 'is_active' => true,
                ]);
                $route->stages()->delete();
                foreach ($data['stages'] as $order => [$day, $from, $to, $minutes, $overnight, $highest, $mode, $note]) {
                    $a = $stops[$from];
                    $b = $stops[$to];
                    $route->stages()->create([
                        'stage_order' => $order + 1, 'day_number' => $day, 'travel_mode' => $mode,
                        'from_name' => $from, 'to_name' => $to,
                        'from_latitude' => $a['latitude'], 'from_longitude' => $a['longitude'], 'from_place_id' => $a['place_id'],
                        'to_latitude' => $b['latitude'], 'to_longitude' => $b['longitude'], 'to_place_id' => $b['place_id'],
                        'walking_duration_minutes' => $minutes ?: null, 'overnight_altitude_m' => $overnight, 'max_altitude_m' => $highest,
                        'difficulty' => $data['difficulty'], 'stage_notes' => $note,
                        'source_name' => 'Typical published itinerary (unverified)',
                    ]);
                }

                return $route;
            });
            if ($route === null) {
                $this->warn('Import the route before refreshing its path: '.$data['slug']);
                continue;
            }

            $routed = 0;
            if (! $this->option('no-geometry')) {
                foreach ($route->stages()->get() as $stage) {
                    $via = array_map(fn ($name) => ['name' => $name] + $stops[$name], $data['via'][$stage->from_name.'|'.$stage->to_name] ?? []);
                    $routed += $this->routeStage($routing, $stage, $via) ? 1 : 0;
                }
            }
            $route->update(['total_distance_km' => round((float) $route->stages()->where('travel_mode', 'walk')->sum('distance_km'), 1) ?: null]);
            $rows[] = [$route->name, count($data['stages']), $matched.'/'.count($stops), $routed];
            $this->output->write('.');
        }
        $this->newLine();
        $this->table(['Route', 'Stages', 'Stops matched to OSM', 'Stages with walking path'], $rows);

        return self::SUCCESS;
    }

    /** Nearest destination, OSM place or attraction with this name (or an alias) within the match radius. */
    private function resolve(PlaceNameNormalizer $names, string $name, array $aliases, float $lat, float $lng): array
    {
        $keys = array_values(array_unique(array_filter(array_map(fn ($n) => $names->normalizeForComparison($n), [$name, ...$aliases]))));
        $dLat = self::MATCH_RADIUS_KM / 111.0;
        $dLng = self::MATCH_RADIUS_KM / (111.0 * cos(deg2rad($lat)));
        $best = null;
        $consider = function ($rows, string $kind) use (&$best, $lat, $lng): void {
            foreach ($rows as $row) {
                $km = $this->km($lat, $lng, (float) $row->latitude, (float) $row->longitude);
                if ($km <= self::MATCH_RADIUS_KM && ($best === null || $km < $best['km'])) {
                    $best = ['latitude' => (float) $row->latitude, 'longitude' => (float) $row->longitude, 'km' => $km,
                        'place_id' => $kind === 'place' ? $row->id : null, 'matched' => true];
                }
            }
        };
        $box = fn ($query) => $query->whereBetween('latitude', [$lat - $dLat, $lat + $dLat])->whereBetween('longitude', [$lng - $dLng, $lng + $dLng]);
        $consider($box(Destination::query())->whereIn('normalized_name', $keys)->get(['id', 'latitude', 'longitude']), 'destination');
        // OSM places carry no normalised name column, so compare names in PHP inside the search box.
        $consider($box(Place::query())->whereNull('merged_into_place_id')->whereNotNull('name')
            ->get(['id', 'name', 'name_en', 'latitude', 'longitude'])
            ->filter(fn ($place) => in_array($names->normalizeForComparison($place->name), $keys, true)
                || ($place->name_en && in_array($names->normalizeForComparison($place->name_en), $keys, true))), 'place');
        $consider($box(Attraction::query())->whereIn('normalized_name', $keys)->where('is_active', true)->get(['id', 'latitude', 'longitude']), 'attraction');

        return $best ?? ['latitude' => $lat, 'longitude' => $lng, 'km' => 0, 'place_id' => null, 'matched' => false];
    }

    private function routeStage(RoutingService $routing, $stage, array $via = []): bool
    {
        if ($stage->travel_mode === 'rest' || ($stage->from_latitude === $stage->to_latitude && $stage->from_longitude === $stage->to_longitude)) {
            return false;
        }
        $straight = $this->km($stage->from_latitude, $stage->from_longitude, $stage->to_latitude, $stage->to_longitude);
        $provider = match ($stage->travel_mode) {
            'walk' => 'osrm_foot', 'jeep' => 'osrm', default => null
        };
        $result = null;
        $points = [
            ['latitude' => $stage->from_latitude, 'longitude' => $stage->from_longitude],
            ...array_map(fn ($point) => ['latitude' => $point['latitude'], 'longitude' => $point['longitude']], $via),
            ['latitude' => $stage->to_latitude, 'longitude' => $stage->to_longitude],
        ];
        if ($provider !== null) {
            for ($attempt = 0; $attempt < 3 && $result === null; $attempt++) {
                try {
                    Sleep::usleep(1_100_000);
                    $result = $routing->route($points, 'driving', $provider);
                } catch (GeographicException $exception) {
                    if ($exception->status !== 429) {
                        break;
                    }
                    Sleep::sleep(max(1, (int) ($exception->retryAfter ?? 2)));
                } catch (Throwable) {
                    break;
                }
            }
        }
        $km = $result ? $result['distance_meters'] / 1000 : null;
        // The router snaps each end to the nearest mapped path; a far snap means it routed somewhere else.
        $snapped = $result !== null && count($result['waypoints'] ?? []) === count($points);
        if ($snapped) {
            foreach ($points as $index => $point) {
                $snap = $result['waypoints'][$index];
                $limit = $index > 0 && $index < count($points) - 1 ? 0.15 : self::MAX_SNAP_KM;
                $snapped = $snapped && $this->km($point['latitude'], $point['longitude'], $snap['latitude'], $snap['longitude']) <= $limit;
            }
        }
        if ($snapped && $km >= $straight * 0.95 && $km <= max(1.0, $straight * self::MAX_DETOUR)) {
            $stage->update([
                'geometry_json' => ['type' => 'LineString', 'coordinates' => $this->thin($result['geometry']['coordinates']),
                    'trail_stops' => array_map(fn ($point) => ['name' => $point['name'], 'latitude' => $point['latitude'], 'longitude' => $point['longitude']], $via)],
                'geometry_source' => $provider === 'osrm_foot' ? 'walking_router' : 'road_router',
                'distance_km' => round($km, 2),
            ]);

            return true;
        }
        // A temporary provider failure must not erase an already stored path.
        if ($stage->geometry_source !== 'walking_router' && $stage->geometry_source !== 'road_router') {
            $stage->update(['geometry_json' => null, 'geometry_source' => 'straight_line', 'distance_km' => null]);
        }

        return false;
    }

    /** Keep long paths light for the map while preserving their shape and both ends. */
    private function thin(array $coordinates): array
    {
        $count = count($coordinates);
        if ($count <= self::MAX_LINE_POINTS) {
            return $coordinates;
        }
        $step = $count / (self::MAX_LINE_POINTS - 1);
        $kept = [];
        for ($i = 0; $i < self::MAX_LINE_POINTS - 1; $i++) {
            $kept[] = $coordinates[(int) floor($i * $step)];
        }
        $kept[] = $coordinates[$count - 1];

        return $kept;
    }

    private function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
