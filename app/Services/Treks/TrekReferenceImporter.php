<?php

namespace App\Services\Treks;

use App\Models\OsmImportRun;
use App\Models\TravelPackage;
use App\Models\TrekkingRoute;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Imports the selected trekking packages from the configured reference site as unpublished,
 * unverified trekking_routes rows (source_type = web_reference).
 *
 * Politeness: robots.txt is read first and every disallowed path is skipped; requests are spaced by
 * the larger of the robots Crawl-delay and the configured delay; one identifying user agent is sent and
 * nothing is retried around a refusal. Safety: a package is matched by source URL or package id, so a
 * re-run updates rather than duplicates; fields an administrator confirmed are never overwritten; once a
 * package is verified its day-wise stages are kept and a changed source page is flagged for review.
 * Runs are recorded in the existing import-run history (osm_import_runs) unless --dry-run is used.
 */
final class TrekReferenceImporter
{
    public function __construct(private TrekReferenceParser $parser, private TrekStopLocator $locator) {}

    /**
     * @param  list<string>  $only  Package keys from config('trek_references.packages'); empty = all.
     * @return array{run_id: ?int, status: string, results: list<array<string, mixed>>}
     */
    public function import(array $only = [], bool $dryRun = false, ?User $actor = null): array
    {
        $source = config('trek_references.source');
        $packages = (array) config('trek_references.packages');
        if ($only !== []) {
            $unknown = array_diff($only, array_keys($packages));
            if ($unknown !== []) {
                throw new InvalidArgumentException('Not a selected package: '.implode(', ', $unknown).'. Add it to config/trek_references.php first.');
            }
            $packages = array_intersect_key($packages, array_flip($only));
        }
        $started = microtime(true);
        $run = $dryRun ? null : OsmImportRun::create([
            'requested_by_user_id' => $actor?->id, 'operation' => 'import', 'source_provider' => $source['key'],
            'scope' => ['source' => 'trek_reference', 'provider' => $source['key'], 'packages' => array_keys($packages)],
            'fingerprint' => hash('sha256', json_encode([$source['base_url'], array_keys($packages)])),
            'status' => 'running', 'started_at' => now(), 'heartbeat_at' => now(), 'is_dry_run' => false,
            'counters' => ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'source_changed' => 0, 'blocked' => 0, 'failed' => 0],
        ]);

        $robots = $this->robots($source);
        $delayMs = max((int) $source['delay_ms'], (int) ceil(($robots->crawlDelay ?? 0) * 1000));
        $results = [];
        $first = true;
        foreach ($packages as $key => $package) {
            $url = rtrim($source['base_url'], '/').'/'.ltrim($package['path'], '/');
            // The full catalog import owns a page once it has read it; importing it here again would duplicate it.
            if (TravelPackage::where('source_url_hash', hash('sha256', $url))->exists()) {
                $results[] = ['package' => $key, 'status' => 'unchanged', 'message' => 'Already managed by catalog:import-nepal-himalayan-hiker; not fetched.', 'url' => $url];

                continue;
            }
            if (! $robots->allows('/'.ltrim($package['path'], '/'))) {
                $results[] = ['package' => $key, 'status' => 'blocked', 'message' => 'Disallowed by robots.txt; not fetched.', 'url' => $url];

                continue;
            }
            if (! $first) {
                Sleep::usleep($delayMs * 1000);
            }
            $first = false;
            try {
                $response = Http::withUserAgent($source['user_agent'])->timeout((int) $source['timeout'])
                    ->accept('text/html')->get($url);
            } catch (ConnectionException $exception) {
                $results[] = ['package' => $key, 'status' => 'failed', 'message' => 'Connection failed: '.Str::limit($exception->getMessage(), 160), 'url' => $url];

                continue;
            }
            if (! $response->successful()) {
                $results[] = ['package' => $key, 'status' => 'failed', 'message' => 'HTTP '.$response->status().'; nothing changed.', 'url' => $url];

                continue;
            }
            $data = $this->parser->parse($response->body(), $url);
            if ($data['name'] === null || $data['days'] === []) {
                $results[] = ['package' => $key, 'status' => 'failed', 'message' => 'The page has no recognisable package name or day-by-day itinerary.', 'url' => $url];

                continue;
            }
            $results[] = $this->store($key, $package, $data, $source, $dryRun);
        }

        $counts = array_count_values(array_column($results, 'status'));
        $status = match (true) {
            $results === [] || ($counts['failed'] ?? 0) + ($counts['blocked'] ?? 0) === count($results) => 'failed',
            ($counts['failed'] ?? 0) + ($counts['blocked'] ?? 0) > 0 => 'partial',
            default => 'succeeded',
        };
        $run?->forceFill([
            'status' => $status, 'finished_at' => now(), 'heartbeat_at' => now(),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'counters' => array_replace($run->counters, array_intersect_key($counts, $run->counters)),
            'error' => collect($results)->whereIn('status', ['failed', 'blocked'])->map(fn ($row) => $row['package'].': '.$row['message'])->implode("\n") ?: null,
            // Same shape as the catalog import report, so the existing Error CSV download works.
            'error_report' => ['errors' => collect($results)->whereIn('status', ['failed', 'blocked'])
                ->map(fn ($row) => ['index' => $row['package'], 'name' => $row['url'], 'reason' => $row['status'].': '.$row['message']])->values()->all()],
        ])->save();

        return ['run_id' => $run?->id, 'status' => $status, 'results' => $results];
    }

    private function robots(array $source): RobotsPolicy
    {
        try {
            $response = Http::withUserAgent($source['user_agent'])->timeout((int) $source['timeout'])
                ->get(rtrim($source['base_url'], '/').'/robots.txt');
        } catch (ConnectionException) {
            return RobotsPolicy::denyAll();
        }
        // No robots file means no restrictions; an error response means the rules are unknown, so stop.
        if (in_array($response->status(), [404, 410], true)) {
            return RobotsPolicy::allowAll();
        }

        return $response->successful() ? RobotsPolicy::parse($response->body(), $source['user_agent']) : RobotsPolicy::denyAll();
    }

    private function store(string $key, array $package, array $data, array $source, bool $dryRun): array
    {
        $hash = hash('sha256', json_encode(array_diff_key($data, ['warnings' => true]), JSON_THROW_ON_ERROR));
        $existing = TrekkingRoute::where('source_type', 'web_reference')
            ->where(fn ($query) => $query->where('source_url', $data['source_url'])->orWhere('external_id', $data['external_id']))
            ->orderBy('id')->first();
        $linked = isset($package['linked_route'])
            ? TrekkingRoute::where('slug', $package['linked_route'])->where('source_type', '!=', 'web_reference')->first(['id', 'destination_id'])
            : null;
        $stages = $this->stages($data, $source);
        $unplaced = collect($stages)->filter(fn ($stage) => $stage['from_latitude'] === null || $stage['to_latitude'] === null)->count();
        $summary = ['package' => $key, 'name' => $data['name'], 'url' => $data['source_url'], 'days' => count($data['days']),
            'price' => $data['price'] === null ? null : $data['currency'].' '.number_format($data['price'], 2),
            'unplaced_stages' => $unplaced, 'warnings' => $data['warnings']];

        $fields = [
            'name' => mb_substr($data['name'], 0, 180), 'region' => $data['region'] ? mb_substr($data['region'], 0, 120) : null,
            'description' => $data['description'], 'difficulty' => $data['difficulty'], 'typical_days' => $data['duration_days'],
            'start_name' => $data['start_name'] ? mb_substr($data['start_name'], 0, 150) : null,
            'end_name' => $data['end_name'] ? mb_substr($data['end_name'], 0, 150) : null,
            'max_altitude_m' => $data['max_altitude_m'], 'total_distance_km' => $data['total_distance_km'],
            'season_notes' => $data['season'], 'published_price' => $data['price'], 'price_currency' => $data['currency'],
            'price_basis' => $data['price_basis'], 'accommodation_summary' => $this->short($data['accommodation']),
            'meals_summary' => $this->short($data['meals']), 'transport_summary' => $this->short($data['transport']),
            'inclusions' => $data['inclusions'] ?: null, 'exclusions' => $data['exclusions'] ?: null,
        ];

        if ($existing !== null && $existing->source_hash === $hash) {
            if (! $dryRun) {
                $existing->forceFill(['import_status' => $existing->import_status === 'source_changed' ? 'source_changed' : 'unchanged', 'imported_at' => now()])->save();
            }

            return $summary + ['status' => 'unchanged', 'route_id' => $existing->id, 'message' => 'No change since the last import.'];
        }
        $status = $existing === null ? 'created' : ($existing->isVerified() ? 'source_changed' : 'updated');
        $message = match ($status) {
            'created' => 'Imported as an unpublished, unverified reference package.',
            'updated' => 'Unverified package refreshed; confirmed fields were kept.',
            default => 'The source page changed after verification. Day-wise stages were kept; review the package.',
        };
        if ($dryRun) {
            return $summary + ['status' => $status, 'route_id' => $existing?->id, 'message' => '[dry run] '.$message];
        }

        $route = DB::transaction(function () use ($existing, $fields, $data, $source, $linked, $hash, $status, $stages) {
            $locked = array_flip($existing?->verified_fields ?? []);
            $values = $existing === null ? $fields : array_diff_key($fields, $locked);
            $meta = ['source_type' => 'web_reference', 'external_id' => $data['external_id'], 'source_url' => mb_substr($data['source_url'], 0, 500),
                'source_name' => mb_substr($source['name'].' (published itinerary, imported '.now()->toDateString().')', 0, 180),
                'source_hash' => $hash, 'import_status' => $status, 'imported_at' => now()];
            if ($existing === null) {
                $route = TrekkingRoute::create($values + $meta + [
                    'slug' => $this->slug($data['external_id']), 'route_type' => 'trek', 'is_active' => false, 'readiness_status' => 'imported',
                    'linked_route_id' => $linked?->id, 'destination_id' => $linked?->destination_id,
                ]);
            } else {
                $route = $existing;
                $route->forceFill($values + $meta + ($route->linked_route_id === null && $linked ? ['linked_route_id' => $linked->id] : []))->save();
            }
            if ($status !== 'source_changed') {
                $route->stages()->delete();
                foreach ($stages as $stage) {
                    $route->stages()->create($stage + ['difficulty' => $route->difficulty]);
                }
            }

            return $route;
        });

        return $summary + ['status' => $status, 'route_id' => $route->id, 'message' => $message];
    }

    /** One stage per published day, in the published order. Unknown values stay null. */
    private function stages(array $data, array $source): array
    {
        $stages = [];
        foreach ($data['days'] as $index => $day) {
            $from = $this->locator->locate($day['from']);
            $to = $day['to'] === $day['from'] ? $from : $this->locator->locate($day['to']);
            $stages[] = [
                'stage_order' => $index + 1, 'day_number' => $day['day'], 'travel_mode' => $day['mode'],
                'from_name' => $day['from'] ? mb_substr($day['from'], 0, 150) : null, 'to_name' => $day['to'] ? mb_substr($day['to'], 0, 150) : null,
                'from_latitude' => $from['latitude'] ?? null, 'from_longitude' => $from['longitude'] ?? null,
                'to_latitude' => $to['latitude'] ?? null, 'to_longitude' => $to['longitude'] ?? null,
                'walking_duration_minutes' => $day['walking_minutes'], 'distance_km' => $day['distance_km'],
                'max_altitude_m' => $day['altitude_m'] !== null && $day['altitude_m'] <= 9000 ? $day['altitude_m'] : null,
                'title' => $day['title'] ? mb_substr($day['title'], 0, 180) : null, 'description' => $day['description'],
                'activity' => $day['activity'] ? mb_substr($day['activity'], 0, 80) : null,
                'accommodation' => $day['accommodation'] ? mb_substr($day['accommodation'], 0, 150) : null,
                'meals' => $day['meals'] ? mb_substr($day['meals'], 0, 150) : null,
                'geometry_source' => 'straight_line',
                'source_name' => mb_substr($source['name'].' (published itinerary)', 0, 180), 'source_url' => mb_substr($data['source_url'], 0, 500),
            ];
        }

        return $stages;
    }

    private function slug(string $externalId): string
    {
        $base = 'ref-'.(Str::slug($externalId) ?: 'trek');
        $slug = $base;
        for ($suffix = 2; TrekkingRoute::where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return mb_substr($slug, 0, 200);
    }

    private function short(?string $value): ?string
    {
        return $value === null ? null : mb_substr($value, 0, 255);
    }
}
