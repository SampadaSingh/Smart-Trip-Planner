<?php

namespace App\Services\Geographic;

use App\Models\OsmImportLog;
use App\Models\Place;
use Generator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

class OsmImportService
{
    public function __construct(
        private OsmCategoryMapper $categories,
        private GeometryService $geometry,
        private ?PlaceNameNormalizer $normalizer = null,
        private ?NepalBoundaryValidator $boundary = null,
    ) {
        $this->normalizer ??= new PlaceNameNormalizer;
        $this->boundary ??= new NepalBoundaryValidator;
    }

    public function import(
        string $file,
        string $country = 'NP',
        int $batchSize = 500,
        bool $dryRun = false,
        ?callable $progress = null,
        bool $markStale = false
    ): array {
        $country = strtoupper($country);
        if (! preg_match('/^[A-Z]{2}$/D', $country) || $batchSize < 1 || $batchSize > 2000 || ! is_file($file) || ! is_readable($file)) {
            throw new InvalidArgumentException('Use a readable local file, a two-letter country and batch size 1..2000.');
        }
        $handle = fopen($file, 'rb');
        if (! $handle || ! flock($handle, LOCK_SH | LOCK_NB)) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            throw new InvalidArgumentException('Source file cannot be opened or is being written.');
        }
        $lock = null;
        $log = null;
        $runStarted = now();
        $startedMicro = microtime(true);
        $stats = [
            'records' => 0,
            'eligible' => 0,
            'created' => 0,
            'updated' => 0,
            'duplicate_representations' => 0,
            'skipped' => 0,
            'invalid' => 0,
            'stale_marked' => 0,
            'boundary_warnings' => 0,
            'bytes' => 0,
            'reasons' => [],
        ];
        $samples = [];
        $errorReport = ['boundary_warnings' => [], 'country_tag_mismatches' => [], 'errors' => []];
        $batch = [];
        $bytes = 0;
        $hash = hash_init('sha256');
        $size = filesize($file);

        $placeColumns = array_flip(DB::getSchemaBuilder()->getColumnListing('places'));
        $logColumns = array_flip(DB::getSchemaBuilder()->getColumnListing('osm_import_logs'));

        try {
            if (! $dryRun) {
                $lock = fopen(storage_path('app/private/osm-geojson-import.lock'), 'c');
                if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
                    throw new InvalidArgumentException('Another GeoJSONSeq import is running on this host.');
                }
                $logPayload = [
                    'source_file' => basename($file),
                    'source_bytes' => $size,
                    'country_code' => $country,
                    'status' => 'running',
                    'statistics' => $stats,
                    'samples' => [],
                    'is_dry_run' => false,
                    'started_at' => $runStarted,
                    'heartbeat_at' => $runStarted,
                ];
                $log = OsmImportLog::create(array_intersect_key($logPayload, $logColumns));
            }
            foreach ($this->lines($handle, $hash) as [$line, $raw, $offset]) {
                $stats['records']++;
                $stats['bytes'] = $offset;
                try {
                    if ($raw === null) {
                        throw new InvalidArgumentException('oversized_record');
                    }
                    $feature = json_decode(ltrim($raw, "\xEF\xBB\xBF\x1e \t\r\n"), true, 64, JSON_THROW_ON_ERROR);
                    if (! is_array($feature) || ($feature['type'] ?? null) !== 'Feature' || ! is_array($feature['properties'] ?? null)) {
                        throw new InvalidArgumentException('invalid_feature');
                    }
                    $properties = $feature['properties'];
                    $tags = is_array($properties['tags'] ?? null) ? $properties['tags'] : array_filter($properties, fn ($key) => ! str_starts_with((string) $key, '@'), ARRAY_FILTER_USE_KEY);
                    $category = $this->categories->map($tags);
                    if ($category === null) {
                        $this->skip($stats, $samples, $errorReport, $line, 'irrelevant', false);
                    } else {
                        [$type, $id] = $this->identity($feature, $properties);
                        $position = $this->geometry->representative($feature['geometry'] ?? []);
                        $row = $this->row($tags, $type, $id, $category['slug'], $category['subcategory'], $position, $feature['geometry'], $country, $properties, $errorReport, $stats);
                        $row['name_en'] = $this->text($tags, 'name:en', 255);
                        $row['name_ne'] = $this->text($tags, 'name:ne', 255);
                        $stats['eligible']++;
                        $key = $type.':'.$id;
                        if (isset($batch[$key])) {
                            $stats['duplicate_representations']++;
                            $previousVersion = $batch[$key]['osm_version'];
                            $incomingVersion = $row['osm_version'];
                            if (($previousVersion && $incomingVersion && $incomingVersion < $previousVersion) || (($previousVersion ?? 0) === ($incomingVersion ?? 0) && $row['geometry_rank'] < $batch[$key]['geometry_rank'])) {
                                $row = $batch[$key];
                            }
                            $bytes -= strlen(json_encode($batch[$key], JSON_THROW_ON_ERROR));
                        }
                        $batch[$key] = $row;
                        $bytes += strlen(json_encode($row, JSON_THROW_ON_ERROR));
                    }
                } catch (\JsonException|InvalidArgumentException|\TypeError $exception) {
                    $this->skip($stats, $samples, $errorReport, $line, $exception instanceof \JsonException ? 'malformed_json' : $exception->getMessage(), true);
                }
                if (count($batch) >= $batchSize || $bytes >= config('osm-import.max_batch_bytes')) {
                    $this->flush($batch, $stats, $log, $samples, $dryRun, $placeColumns);
                    $batch = [];
                    $bytes = 0;
                }
                if ($stats['records'] % 10000 === 0) {
                    $log?->update(['statistics' => $stats, 'samples' => $samples, 'heartbeat_at' => now()]);
                    $progress && $progress($stats, $size);
                }
            }
            $this->flush($batch, $stats, $log, $samples, $dryRun, $placeColumns);
            $digest = hash_final($hash);
            if (fstat($handle)['size'] !== $size || $stats['bytes'] !== $size) {
                throw new InvalidArgumentException('Source size changed during import. Rerun a completed immutable snapshot.');
            }
            $status = $stats['invalid'] > 0 ? 'partial' : 'succeeded';

            if ($markStale && ! $dryRun && $status === 'succeeded' && isset($placeColumns['is_stale'], $placeColumns['last_seen_at'])) {
                $stats['stale_marked'] = Place::where('country_code', $country)
                    ->where('is_stale', false)
                    ->where(function ($q) use ($runStarted): void {
                        $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', $runStarted->toDateTimeString());
                    })
                    ->update(['is_stale' => true, 'stale_detected_at' => now()]);
            }

            $durationMs = (int) round((microtime(true) - $startedMicro) * 1000);
            $log?->update(array_intersect_key([
                'status' => $status,
                'source_sha256' => $digest,
                'statistics' => $stats,
                'samples' => $samples,
                'error_report' => $errorReport,
                'duration_ms' => $durationMs,
                'heartbeat_at' => now(),
                'finished_at' => now(),
            ], $logColumns));
            $progress && $progress($stats, $size);

            return [
                'log_id' => $log?->id,
                'status' => $dryRun ? 'dry-run' : $status,
                'duration_ms' => $durationMs,
                'statistics' => $stats,
                'samples' => $samples,
                'error_report' => $errorReport,
                'sha256' => $digest,
            ];
        } catch (Throwable $exception) {
            $durationMs = (int) round((microtime(true) - $startedMicro) * 1000);
            $log?->update(array_intersect_key([
                'status' => 'failed',
                'statistics' => $stats,
                'samples' => $samples,
                'error_report' => $errorReport,
                'duration_ms' => $durationMs,
                'error' => mb_substr($exception->getMessage(), 0, 2000),
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ], $logColumns));
            throw $exception;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    private function lines($handle, $hash): Generator
    {
        $line = 0;
        $limit = config('osm-import.max_record_bytes');
        while (($raw = fgets($handle, $limit + 2)) !== false) {
            $line++;
            hash_update($hash, $raw);
            $oversized = strlen($raw) > $limit;
            while (! str_ends_with($raw, "\n") && ! feof($handle)) {
                $oversized = true;
                $raw = fgets($handle, 65536);
                if ($raw === false) {
                    break;
                }
                hash_update($hash, $raw);
            }
            yield [$line, $oversized ? null : $raw, ftell($handle)];
        }
        if (! feof($handle)) {
            throw new InvalidArgumentException('Source file read failed.');
        }
    }

    private function identity(array $feature, array $properties): array
    {
        $type = $properties['@type'] ?? $properties['osm_type'] ?? null;
        $id = $properties['@id'] ?? $properties['osm_id'] ?? null;
        if ($type === null && is_string($feature['id'] ?? null)) {
            $token = $feature['id'];
            if (preg_match('#^(node|way|relation)/(\d+)$#D', $token, $match)) {
                [, $type, $id] = $match;
            } elseif (preg_match('/^([nwra])(\d+)$/D', $token, $match)) {
                $number = $this->positiveId($match[2]);
                $type = match ($match[1]) {
                    'n' => 'node', 'w' => 'way', 'r' => 'relation', 'a' => $number % 2 === 0 ? 'way' : 'relation'
                };
                $id = $match[1] === 'a' ? intdiv($number, 2) : $number;
            }
        }
        if (! in_array($type, ['node', 'way', 'relation'], true)) {
            throw new InvalidArgumentException('missing_osm_identity');
        }

        return [$type, $this->positiveId($id)];
    }

    private function positiveId(mixed $id): int
    {
        if ((! is_int($id) && ! is_string($id)) || ! preg_match('/^[1-9][0-9]*$/D', (string) $id) || strlen((string) $id) > strlen((string) PHP_INT_MAX) || (strlen((string) $id) === strlen((string) PHP_INT_MAX) && strcmp((string) $id, (string) PHP_INT_MAX) > 0)) {
            throw new InvalidArgumentException('invalid_osm_id');
        }

        return (int) $id;
    }

    private function row(array $tags, string $type, int $id, string $category, string $subcategory, array $point, array $geometry, string $country, array $properties, array &$errorReport, array &$stats): array
    {
        $names = [];
        foreach ($tags as $key => $value) {
            if (is_string($value) && ($key === 'name' || str_starts_with((string) $key, 'name:'))) {
                $names[$key === 'name' ? 'default' : substr($key, 5)] = $value;
            }
        }
        $name = $this->text($tags, 'name', 255) ?? $this->text($tags, 'name:en', 255) ?? 'OSM '.$type.' '.$id;
        $address = $this->text($tags, 'addr:full') ?? implode(', ', array_filter(array_map(fn ($key) => $this->text($tags, $key, 200), ['addr:housenumber', 'addr:street', 'addr:suburb', 'addr:city', 'addr:district', 'addr:postcode'])));
        $website = $this->text($tags, 'website') ?? $this->text($tags, 'contact:website');
        $website = $website && filter_var($website, FILTER_VALIDATE_URL) && in_array(parse_url($website, PHP_URL_SCHEME), ['https', 'http'], true) ? $website : null;
        $sourceCountry = $this->text($tags, 'addr:country', 100);
        $resolvedCountry = $sourceCountry && preg_match('/^[A-Za-z]{2}$/D', $sourceCountry) ? strtoupper($sourceCountry) : $country;

        if ($country === 'NP') {
            $boundsCheck = $this->boundary->validate((float) $point['latitude'], (float) $point['longitude']);
            if ($boundsCheck['in_polygon'] && $resolvedCountry !== 'NP') {
                if (count($errorReport['country_tag_mismatches']) < 50) {
                    $errorReport['country_tag_mismatches'][] = ['osm' => $type.'/'.$id, 'name' => $name, 'addr_country' => $resolvedCountry];
                }
                $resolvedCountry = 'NP';
            } elseif (! $boundsCheck['in_nepal']) {
                $stats['boundary_warnings']++;
                if (count($errorReport['boundary_warnings']) < 50) {
                    $errorReport['boundary_warnings'][] = ['osm' => $type.'/'.$id, 'name' => $name, 'reason' => $boundsCheck['reason']];
                }
            }
        }

        $timestamp = $properties['@timestamp'] ?? null;
        try {
            $timestamp = $timestamp ? Carbon::parse($timestamp)->utc()->toDateTimeString() : null;
        } catch (Throwable) {
            $timestamp = null;
        }
        $nowStr = now()->toDateTimeString();
        $geonamesRaw = $this->text($tags, 'geonames:id', 32);
        $geonamesId = $geonamesRaw && ctype_digit($geonamesRaw) ? (int) $geonamesRaw : null;

        return [
            'osm_type' => $type,
            'osm_id' => $id,
            'name' => $name,
            'normalized_name' => mb_substr($this->normalizer->normalizeForComparison($name), 0, 255),
            'names' => json_encode($names, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'category_slug' => $category,
            'subcategory' => mb_substr($subcategory, 0, 100),
            'latitude' => $point['latitude'],
            'longitude' => $point['longitude'],
            'coordinate_source' => $point['source'],
            'address' => $address ?: null,
            'country_code' => $resolvedCountry,
            'city' => $this->text($tags, 'addr:city', 180),
            'description' => $this->text($tags, 'description'),
            'opening_hours' => $this->text($tags, 'opening_hours'),
            'website' => $website,
            'phone' => $this->text($tags, 'phone', 200) ?? $this->text($tags, 'contact:phone', 200),
            'email' => $this->text($tags, 'email', 255) ?? $this->text($tags, 'contact:email', 255),
            'wikidata_id' => $this->text($tags, 'wikidata', 64),
            'geonames_id' => $geonamesId,
            'source_license' => 'ODbL-1.0',
            'osm_tags' => json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'geometry' => json_encode($geometry, JSON_THROW_ON_ERROR),
            'geometry_rank' => $point['rank'],
            'osm_version' => isset($properties['@version']) && filter_var($properties['@version'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]) ? (int) $properties['@version'] : null,
            'osm_updated_at' => $timestamp,
            'imported_at' => $nowStr,
            'last_synced_at' => $nowStr,
            'last_seen_at' => $nowStr,
            'is_stale' => false,
            'stale_detected_at' => null,
            'created_at' => $nowStr,
            'updated_at' => $nowStr,
        ];
    }

    private function text(array $tags, string $key, int $limit = 10000): ?string
    {
        $value = $tags[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $limit) : null;
    }

    private function skip(array &$stats, array &$samples, array &$errorReport, int $line, string $reason, bool $invalid): void
    {
        $reason = mb_substr($reason, 0, 150);
        if (! isset($stats['reasons'][$reason]) && count($stats['reasons']) >= 50) {
            $reason = 'other_validation_failure';
        }
        $stats[$invalid ? 'invalid' : 'skipped']++;
        $stats['reasons'][$reason] = ($stats['reasons'][$reason] ?? 0) + 1;
        if ($invalid && count($samples) < config('osm-import.error_sample_limit')) {
            $samples[] = ['line' => $line, 'reason' => $reason];
            $errorReport['errors'][] = ['line' => $line, 'reason' => $reason];
        }
    }

    private function flush(array $batch, array &$stats, ?OsmImportLog $log, array $samples, bool $dryRun, array $placeColumns): void
    {
        if ($dryRun || $batch === []) {
            return;
        }
        $delta = DB::transaction(function () use ($batch, $placeColumns) {
            $now = now();
            $categoryRows = [];
            foreach (array_unique(array_column($batch, 'category_slug')) as $slug) {
                $categoryRows[] = ['slug' => $slug, 'name' => config('osm-import.categories.'.$slug.'.name'), 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('place_categories')->upsert($categoryRows, ['slug'], ['name', 'updated_at']);
            $categoryIds = DB::table('place_categories')->pluck('id', 'slug');
            $existing = DB::table('places')->whereIn('osm_type', array_column($batch, 'osm_type'))->whereIn('osm_id', array_column($batch, 'osm_id'))->get(['osm_type', 'osm_id', 'geometry', 'geometry_rank', 'latitude', 'longitude', 'coordinate_source', 'osm_version'])->keyBy(fn ($row) => $row->osm_type.':'.$row->osm_id);
            $created = $updated = 0;
            $rows = [];
            foreach ($batch as $key => $row) {
                $old = $existing->get($key);
                if ($old && $old->osm_version && $row['osm_version'] && $row['osm_version'] < $old->osm_version) {
                    continue;
                }
                if ($old && $old->geometry_rank > $row['geometry_rank'] && ($old->osm_version ?? 0) === ($row['osm_version'] ?? 0)) {
                    foreach (['geometry', 'geometry_rank', 'latitude', 'longitude', 'coordinate_source'] as $field) {
                        $row[$field] = $old->$field;
                    }
                }
                $row['place_category_id'] = $categoryIds[$row['category_slug']];
                unset($row['category_slug']);
                $row = array_intersect_key($row, $placeColumns);
                $old ? $updated++ : $created++;
                $rows[] = $row;
            }
            if ($rows !== []) {
                DB::table('places')->upsert($rows, ['osm_type', 'osm_id'], array_diff(array_keys($rows[0]), ['osm_type', 'osm_id', 'imported_at', 'created_at']));
            }

            return [$created, $updated];
        }, 3);
        $stats['created'] += $delta[0];
        $stats['updated'] += $delta[1];
        $log?->update(['statistics' => $stats, 'samples' => $samples, 'heartbeat_at' => now()]);
    }
}
