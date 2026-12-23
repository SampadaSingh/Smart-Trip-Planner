<?php

namespace App\Services\TravelPackages;

use App\Models\OsmImportRun;
use App\Models\TravelPackage;
use App\Models\TravelPackageDay;
use App\Models\TrekkingRoute;
use App\Services\Treks\TrekStopLocator;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Imports the configured operator's packages as unpublished, unreviewed travel_packages rows.
 *
 * Every run reads robots.txt and all permitted listings first, saves a discovery report, then reads the
 * selected detail pages one at a time. A package is matched by its canonical URL, so a re-run updates
 * and never duplicates; a content hash detects unchanged pages. Reviewed packages are never overwritten:
 * a changed page only marks them "source changed" until an administrator returns them to review. Fields
 * an administrator corrected are always kept. A dry run writes report files and no database rows.
 */
final class TravelPackageImporter
{
    private const COUNTERS = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'source_changed' => 0, 'skipped' => 0, 'blocked' => 0, 'failed' => 0];

    /** @var array<string, ?array> */
    private array $places = [];

    private PackageDiscovery $discovery;

    public function __construct(
        private SourceClient $client,
        private TravelPackageParser $parser,
        private TrekStopLocator $locator,
        private PreviousSourceRecords $previous,
    ) {
        // Listings and detail pages share one client, so the pause and robots rules cover the whole run.
        $this->discovery = new PackageDiscovery($client);
    }

    /**
     * @param  array{category?: ?string, limit?: ?int, only?: list<string>, dry_run?: bool, refresh?: bool, replace_source?: bool, images?: bool}  $options
     * @param  Closure(string): void|null  $progress
     */
    public function import(array $options = [], ?Closure $progress = null): array
    {
        $options += ['category' => null, 'limit' => null, 'only' => [], 'dry_run' => false, 'refresh' => false, 'replace_source' => false, 'images' => true];
        $progress ??= fn () => null;
        $source = config('travel_packages.source');
        $categories = array_keys((array) config('travel_packages.listings'));
        if ($options['category'] !== null && ! in_array($options['category'], $categories, true)) {
            throw new InvalidArgumentException('Unknown category "'.$options['category'].'". Use one of: '.implode(', ', $categories).'.');
        }
        $started = microtime(true);
        $stamp = now()->format('Ymd-His').($options['dry_run'] ? '-dry-run' : '');
        $scope = ['source' => 'travel_packages', 'provider' => $source['key'], 'options' => $options];
        $run = $options['dry_run'] ? null : OsmImportRun::create([
            'operation' => 'import', 'source_provider' => $source['key'], 'scope' => $scope,
            'fingerprint' => hash('sha256', json_encode([$source['base_url'], $options])), 'status' => 'running',
            'started_at' => now(), 'heartbeat_at' => now(), 'is_dry_run' => false, 'counters' => self::COUNTERS,
        ]);
        $report = ['source' => $source['base_url'], 'run_id' => $run?->id, 'dry_run' => $options['dry_run'], 'options' => $options,
            'started_at' => now()->toIso8601String(), 'discovery' => null, 'results' => [], 'replacement' => null, 'files' => []];

        try {
            $found = $this->discovery->discover();
            $report['discovery'] = ['categories' => $found['categories'], 'unique_packages' => count($found['packages']),
                'types' => array_count_values(array_column($found['packages'], 'type')), 'duplicate_listings_skipped' => $found['duplicates'],
                'blocked_listings' => $found['blocked'], 'listing_pages' => count($found['listings']), 'delay_ms' => $this->client->delayMs()];
            $report['files']['discovery'] = $this->save("discovery-{$stamp}.json", $report['discovery']
                + ['listings_read' => $found['listings'], 'packages' => array_values($found['packages'])]);
            $progress('Discovered '.count($found['packages']).' unique packages on '.count($found['listings']).' listing pages.');

            $selected = $this->select($found['packages'], $options);
            $report['results'] = $this->packages($selected, $options, $run, $progress);
            $complete = $options['category'] === null && $options['limit'] === null && $options['only'] === [] && $found['blocked'] === [];
            if ($options['replace_source']) {
                if ($complete && ! $options['dry_run']) {
                    $this->markRemoved(array_keys($found['packages']));
                }
                $report['replacement'] = $this->previous->replace($options['dry_run'],
                    $options['dry_run'] ? array_column(array_filter($report['results'], fn ($row) => ! in_array($row['status'], ['failed', 'blocked', 'skipped'], true)), 'url') : null, $stamp);
            }
        } catch (SourceRefused $exception) {
            $report['error'] = 'Discovery stopped, nothing was imported: '.$exception->getMessage();
        } catch (Throwable $exception) {
            $run?->forceFill(['status' => 'failed', 'finished_at' => now(), 'error' => Str::limit($exception->getMessage(), 1000)])->save();
            throw $exception;
        }

        $counts = array_count_values(array_column($report['results'], 'status'));
        $problems = ($counts['failed'] ?? 0) + ($counts['blocked'] ?? 0) + ($counts['skipped'] ?? 0);
        $report['counters'] = array_replace(self::COUNTERS, $counts);
        $report['totals'] = ['days' => array_sum(array_column($report['results'], 'days')), 'images' => array_sum(array_column($report['results'], 'images')),
            'images_rejected' => array_sum(array_column($report['results'], 'images_rejected')),
            'unresolved_stops' => array_sum(array_column($report['results'], 'unresolved_stops')), 'images_downloaded' => 0];
        $report['status'] = match (true) {
            isset($report['error']), $report['results'] === [], $problems === count($report['results']) => 'failed',
            $problems > 0 || $report['discovery']['blocked_listings'] !== [] => 'partial',
            default => 'succeeded',
        };
        $report['duration_ms'] = (int) round((microtime(true) - $started) * 1000);
        $report['requests'] = $this->client->requests;
        $report['files']['import'] = $this->save("import-{$stamp}.json", $report);

        $errors = collect($report['results'])->whereIn('status', ['failed', 'blocked', 'skipped']);
        $run?->forceFill([
            'status' => $report['status'], 'finished_at' => now(), 'heartbeat_at' => now(), 'duration_ms' => $report['duration_ms'],
            'counters' => $report['counters'],
            'error' => $report['error'] ?? (Str::limit($errors->map(fn ($row) => $row['url'].': '.$row['message'])->implode("\n"), 5000) ?: null),
            // "errors" has the same shape as the catalog import report, so the existing CSV download works.
            'error_report' => ['errors' => $errors->map(fn ($row) => ['index' => $row['external_id'], 'name' => $row['url'], 'reason' => $row['status'].': '.$row['message']])->values()->all(),
                'discovery' => $report['discovery'], 'totals' => $report['totals'], 'replacement' => $report['replacement'], 'files' => $report['files']],
        ])->save();

        return $report;
    }

    private function select(array $packages, array $options): array
    {
        if ($options['only'] !== []) {
            $only = array_map(fn ($value) => trim((string) $value, '/ '), $options['only']);
            $matches = fn ($package) => in_array($package['external_id'], $only, true) || in_array(basename($package['external_id']), $only, true);
            $unknown = array_filter($only, fn ($value) => ! collect($packages)->contains(fn ($package) => $package['external_id'] === $value || basename($package['external_id']) === $value));
            if ($unknown !== []) {
                throw new InvalidArgumentException('Not listed on the source site: '.implode(', ', $unknown).'.');
            }
            $packages = array_filter($packages, $matches);
        }
        if ($options['category'] !== null) {
            $packages = array_filter($packages, fn ($package) => in_array($options['category'], $package['categories'], true));
        }

        return $options['limit'] === null ? $packages : array_slice($packages, 0, max(0, (int) $options['limit']), true);
    }

    private function packages(array $selected, array $options, ?OsmImportRun $run, Closure $progress): array
    {
        $results = [];
        $seen = [];
        $failures = 0;
        $stopped = null;
        foreach ($selected as $url => $package) {
            $row = ['external_id' => $package['external_id'], 'name' => $package['name'], 'url' => $url, 'type' => $package['type'], 'categories' => $package['categories']];
            if ($stopped !== null) {
                $results[] = $row + ['status' => 'skipped', 'message' => $stopped];

                continue;
            }
            try {
                $data = $this->parser->parse($this->client->html($url), $url);
                $canonical = $this->discovery->canonical($data['canonical_url']) ?? $url;
                if ($canonical !== $url && (isset($selected[$canonical]) || isset($seen[$canonical]))) {
                    $results[] = $row + ['status' => 'skipped', 'message' => 'Same package as '.$canonical.'.'];

                    continue;
                }
                $seen[$canonical] = true;
                if ($data['name'] === null || $data['days'] === []) {
                    throw new SourceRefused('The page has no recognisable package name or day-by-day itinerary.');
                }
                $results[] = $this->store($row, $data, $canonical, $options, $run);
                $failures = 0;
            } catch (SourceRefused $exception) {
                $failures++;
                $results[] = $row + ['status' => $exception->blocked ? 'blocked' : 'failed', 'message' => $exception->getMessage()];
                if ($exception->stop || $failures >= (int) config('travel_packages.max_consecutive_failures')) {
                    $stopped = 'Not requested: the run stopped after '.($exception->stop ? 'the site refused a request.' : $failures.' failures in a row.');
                }
            } catch (Throwable $exception) {
                report($exception);
                $failures++;
                $results[] = $row + ['status' => 'failed', 'message' => 'Could not be stored: '.Str::limit($exception->getMessage(), 200)];
            }
            $last = end($results);
            $progress(count($results).'/'.count($selected).' '.$last['status'].' '.$last['external_id']);
            if (count($results) % 10 === 0) {
                $run?->forceFill(['heartbeat_at' => now()])->save();
            }
        }

        return $results;
    }

    private function store(array $row, array $data, string $url, array $options, ?OsmImportRun $run): array
    {
        $source = config('travel_packages.source');
        $days = $this->days($data['days']);
        $images = $options['images'] ? $data['images']['items'] : [];
        $unresolved = array_sum(array_map(fn ($day) => count($day['unresolved_stops'] ?? []), $days));
        $hash = hash('sha256', json_encode([$row['type'], $row['categories'], array_diff_key($data, array_flip(['images', 'warnings', 'modified_at']))], JSON_THROW_ON_ERROR));
        $imagesHash = $options['images'] ? hash('sha256', json_encode($images, JSON_THROW_ON_ERROR)) : null;
        $existing = TravelPackage::where('source_url_hash', hash('sha256', $url))->first();
        $summary = ['name' => $data['name'], 'url' => $url] + $row + ['days' => count($days), 'images' => count($images),
            'images_rejected' => $options['images'] ? $data['images']['rejected'] : 0, 'unresolved_stops' => $unresolved,
            'price' => $data['price'], 'currency' => $data['currency'], 'warnings' => $data['warnings']];

        $same = $existing !== null && $existing->source_hash === $hash && ($imagesHash === null || $existing->images_hash === $imagesHash);
        $status = match (true) {
            $existing === null => 'created',
            $same && ! ($options['refresh'] && ! $existing->isReviewed()) => 'unchanged',
            $existing->isReviewed() => 'source_changed',
            default => 'updated',
        };
        $message = ['created' => 'Imported unpublished and unreviewed.', 'unchanged' => 'No change since the last import.',
            'updated' => 'Unreviewed package refreshed; administrator corrections were kept.',
            'source_changed' => 'The source changed after review. The reviewed version was kept.'][$status];
        if ($options['dry_run']) {
            return $summary + ['status' => $status, 'message' => $message, 'missing' => array_keys(array_filter(
                array_diff_key($data, array_flip(['images', 'warnings', 'days', 'modified_at', 'price_valid_until', 'trip_code'])), fn ($value) => $value === null || $value === []))];
        }

        $package = DB::transaction(function () use ($existing, $status, $data, $days, $images, $hash, $imagesHash, $row, $url, $source, $run, $unresolved) {
            $touch = ['import_status' => $status, 'imported_at' => now(), 'last_import_run_id' => $run?->id];
            if (in_array($status, ['unchanged', 'source_changed'], true)) {
                $existing->forceFill($touch)->save();

                return $existing;
            }
            $values = $this->values($data);
            $values['package_type'] = $row['type'];
            $values = array_diff_key($values, array_flip($existing?->locked_fields ?? []));
            $meta = ['source_categories' => $row['categories'], 'source_label' => $this->cut($data['source_label'], 120), 'source_name' => $source['name'],
                'trip_code' => $this->cut($data['trip_code'], 40), 'source_hash' => $hash, 'source_modified_at' => $data['modified_at'],
                'import_warnings' => $data['warnings'] ?: null, 'unresolved_stop_count' => $unresolved,
                'attribution' => 'Itinerary published by '.$source['name'].' ('.$url.'), read '.now()->toDateString().'. Short excerpts and facts only; all rights remain with the publisher.'];
            $package = $existing ?? new TravelPackage(['slug' => $this->slug($row), 'source_key' => $source['key'], 'source_url' => $url,
                'source_url_hash' => hash('sha256', $url), 'external_id' => $row['external_id'], 'review_status' => 'pending', 'is_published' => false,
                'linked_route_id' => $this->curatedRoute($row['external_id'])]);
            $package->forceFill($values + $meta + $touch)->save();
            $package->days()->delete();
            foreach ($days as $day) {
                $package->days()->create($day);
            }
            // --no-images leaves photo references from an earlier import alone.
            if ($imagesHash !== null) {
                $package->images()->delete();
                foreach ($images as $index => $image) {
                    $package->images()->create(['source_order' => $index + 1, 'day_number' => $image['day'], 'image_url' => $image['url'],
                        'image_url_hash' => hash('sha256', $image['url']), 'thumbnail_url' => $image['thumbnail_url'], 'source_page_url' => $url,
                        'provider' => $source['name'], 'is_primary' => $index === 0]
                        + array_intersect_key($image, array_flip(['caption', 'alt_text', 'creator', 'license', 'license_url', 'local_storage_permitted'])));
                }
                $package->images_hash = $imagesHash;
            }
            $package->missing_fields = array_keys($package->missingFields());
            $package->save();

            return $package;
        });

        return $summary + ['status' => $status, 'message' => $message, 'package_id' => $package->id, 'missing' => $package->missing_fields ?? []];
    }

    private function values(array $data): array
    {
        return [
            'name' => $this->cut($data['name'], 200), 'description' => $data['description'], 'region' => $this->cut($data['region'], 120),
            'duration_days' => $data['duration_days'], 'duration_nights' => $data['duration_nights'],
            'start_name' => $this->cut($data['start_name'], 150), 'end_name' => $this->cut($data['end_name'], 150),
            'difficulty' => $data['difficulty'], 'difficulty_label' => $this->cut($data['difficulty_label'], 60), 'max_altitude_m' => $data['max_altitude_m'],
            'published_price' => $data['price'], 'price_currency' => $data['currency'], 'price_basis' => $this->cut($data['price_basis'], 120),
            'price_valid_until' => $data['price_valid_until'], 'best_season' => $this->cut($data['best_season'], 255),
            'accommodation_summary' => $this->cut($data['accommodation'], 255), 'meals_summary' => $this->cut($data['meals'], 255),
            'transport_summary' => $this->cut($data['transport'], 255), 'permit_notes' => $this->cut($data['permits'], 255),
            'group_size' => $this->cut($data['group_size'], 120), 'inclusions' => $data['inclusions'] ?: null, 'exclusions' => $data['exclusions'] ?: null,
        ];
    }

    /** One row per published day in page order; stops are placed only on an exact catalog name match. */
    private function days(array $days): array
    {
        $rows = [];
        foreach ($days as $index => $day) {
            $from = $this->place($day['from']);
            $to = $this->place($day['to']);
            $row = [
                'source_order' => $index + 1, 'day_number' => $day['day'], 'title' => $this->cut($day['title'], 255),
                'route_text' => $this->cut($day['route_text'], 255), 'from_name' => $this->cut($day['from'], 150), 'to_name' => $this->cut($day['to'], 150),
                'description' => $day['description'], 'activity' => $this->cut($day['activity'], 120),
                'distance_km' => $day['distance_km'], 'distance_text' => $this->cut($day['distance_text'], 60),
                'duration_minutes' => $day['duration_minutes'], 'duration_text' => $this->cut($day['duration_text'], 60),
                'altitude_m' => $day['altitude_m'], 'elevation_gain_m' => null, 'elevation_loss_m' => null,
                'accommodation' => $this->cut($day['accommodation'], 180), 'meals' => $this->cut($day['meals'], 180),
                'from_latitude' => $from['latitude'] ?? null, 'from_longitude' => $from['longitude'] ?? null,
                'to_latitude' => $to['latitude'] ?? null, 'to_longitude' => $to['longitude'] ?? null, 'source_url' => $day['source_url'],
            ];
            $row['unresolved_stops'] = array_values(array_unique(array_filter([$from === null ? $day['from'] : null, $to === null ? $day['to'] : null]))) ?: null;
            $row['missing_fields'] = array_values(array_filter(array_keys(TravelPackageDay::EXPECTED), fn ($field) => $row[$field] === null)) ?: null;
            $rows[] = $row;
        }

        return $rows;
    }

    private function place(?string $name): ?array
    {
        if ($name === null) {
            return null;
        }
        if (! array_key_exists($name, $this->places)) {
            $this->places[$name] = $this->locator->locate($name);
        }

        return $this->places[$name];
    }

    /** The curated route a package supplements, from the pairs already chosen in config/trek_references.php. */
    private function curatedRoute(string $externalId): ?int
    {
        $slug = config('trek_route_links', [])[$externalId]
            ?? (str_starts_with($externalId, 'treks/') ? config('trek_references.packages.'.basename($externalId).'.linked_route') : null);

        return $slug ? TrekkingRoute::where('slug', $slug)->where('source_type', 'curated')->value('id') : null;
    }

    private function markRemoved(array $urls): void
    {
        TravelPackage::where('source_key', config('travel_packages.source.key'))
            ->whereNotIn('source_url_hash', array_map(fn ($url) => hash('sha256', $url), $urls))
            ->update(['import_status' => 'source_removed']);
    }

    private function slug(array $row): string
    {
        $base = basename($row['external_id']);
        $slug = TravelPackage::where('slug', $base)->exists() ? $base.'-'.str_replace('_', '-', $row['type']) : $base;
        for ($suffix = 2; TravelPackage::where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }

    private function save(string $file, array $data): string
    {
        $path = trim((string) config('travel_packages.report_directory'), '/').'/'.$file;
        Storage::disk('local')->put($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return $path;
    }

    private function cut(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }
}
