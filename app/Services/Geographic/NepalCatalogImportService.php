<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\OsmImportRun;
use App\Models\PlaceAlias;
use App\Models\PlaceDuplicateCandidate;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class NepalCatalogImportService
{
    public function __construct(
        private PlaceNameNormalizer $normalizer,
        private NepalBoundaryValidator $boundary,
        private PlaceMatchingService $matcher,
        private SourcePrecedenceService $precedence,
        private DataQualityScoreService $scores,
        private OpenStreetMapImportService $osmImports,
        private OsmCategoryMapper $categoryMapper,
        private GeometryService $geometry,
    ) {}

    /**
     * Idempotent ingestion pipeline for Nepal structured JSON / GeoJSONSeq snapshots
     * supporting OSM, NTB, Official Authority, Wikidata, and GeoNames providers.
     */
    public function importSnapshot(
        string $file,
        string $provider = 'osm',
        bool $dryRun = false,
        bool $markStale = false,
        ?User $actor = null
    ): array {
        if (! is_file($file) || ! is_readable($file)) {
            throw new InvalidArgumentException("Import file is not readable: {$file}");
        }
        if (! in_array($provider, ['osm', 'ntb', 'official_authority', 'wikidata', 'geonames'], true)) {
            throw new InvalidArgumentException("Unsupported provider: {$provider}");
        }

        $startedMicro = microtime(true);
        $sourceTimestamp = Carbon::createFromTimestamp(filemtime($file) ?: time());
        $counters = [
            'total' => 0,
            'created' => 0,
            'updated' => 0,
            'protected' => 0,
            'deduplicated' => 0,
            'duplicate_candidates' => 0,
            'review_tasks' => 0,
            'skipped' => 0,
            'failed' => 0,
            'stale_marked' => 0,
        ];
        $errorReport = [
            'errors' => [],
            'outside_nepal' => [],
            'deduplicated' => [],
            'conflicts_queued' => [],
        ];

        $records = $this->parseRecords($file, $provider, $counters, $errorReport);
        $fingerprint = hash_file('sha256', $file) ?: hash('sha256', $file);

        $run = null;
        if (! $dryRun) {
            $run = OsmImportRun::create([
                'requested_by_user_id' => $actor?->id,
                'operation' => 'import',
                'source_provider' => $provider,
                'source_timestamp' => $sourceTimestamp,
                'snapshot_version' => basename($file),
                'is_dry_run' => false,
                'scope' => [
                    'source' => 'nepal_catalog',
                    'provider' => $provider,
                    'file' => basename($file),
                    'mark_stale' => $markStale,
                ],
                'fingerprint' => $fingerprint,
                'status' => 'running',
                'counters' => $counters,
                'started_at' => now(),
                'heartbeat_at' => now(),
            ]);
        }

        $seenOsmKeys = [];
        $activeDestinations = Destination::where('country_code', 'NP')->where('is_active', true)->get();

        try {
            foreach ($records as $index => $record) {
                $counters['total']++;
                try {
                    if ($provider === 'wikidata') {
                        // The source does not verify visitor operations or accessibility.
                        unset($record['opening_hours'], $record['entrance_fee'], $record['nepali_entrance_fee'], $record['fee_currency'],
                            $record['fee_basis'], $record['accessibility_notes'], $record['hours_status']);
                    }
                    $name = $this->normalizer->normalizeWhitespace((string) ($record['name'] ?? ''));
                    if ($name === '') {
                        $counters['skipped']++;
                        $errorReport['errors'][] = ['index' => $index, 'reason' => 'missing_name'];

                        continue;
                    }

                    $lat = isset($record['latitude']) && is_numeric($record['latitude']) ? (float) $record['latitude'] : null;
                    $lng = isset($record['longitude']) && is_numeric($record['longitude']) ? (float) $record['longitude'] : null;
                    $bounds = $this->boundary->validate($lat, $lng);

                    if (! $bounds['valid_coordinates'] || ! $this->boundary->isWithinNepal($lat, $lng)) {
                        $counters['skipped']++;
                        $errorReport['outside_nepal'][] = [
                            'index' => $index,
                            'name' => $name,
                            'latitude' => $lat,
                            'longitude' => $lng,
                            'reason' => $bounds['reason'],
                        ];

                        continue;
                    }

                    $osmType = $record['osm_type'] ?? null;
                    $osmId = isset($record['osm_id']) ? (int) $record['osm_id'] : null;
                    if ($osmType && $osmId) {
                        $seenOsmKeys[] = $osmType.':'.$osmId;
                    }

                    $destination = $this->resolveDestination($record, $lat, $lng, $activeDestinations);
                    if ($destination === null) {
                        $counters['skipped']++;
                        $errorReport['errors'][] = ['index' => $index, 'name' => $name, 'reason' => 'no_nepal_destination_match'];

                        continue;
                    }

                    if ($dryRun) {
                        $existing = $this->findExistingAttraction($record, $destination->id, $lat, $lng);
                        if ($existing === null) {
                            $counters['created']++;
                        } else {
                            $counters['updated']++;
                            if ($provider === 'wikidata') {
                                $counters['duplicate_candidates']++;
                            }
                        }

                        continue;
                    }

                    $this->persistNormalizedRecord(
                        $record,
                        $destination,
                        $provider,
                        $run,
                        $actor,
                        $counters,
                        $errorReport
                    );
                } catch (Throwable $exception) {
                    $counters['failed']++;
                    $errorReport['errors'][] = [
                        'index' => $index,
                        'name' => $record['name'] ?? null,
                        'reason' => mb_substr($exception->getMessage(), 0, 250),
                    ];
                }
            }

            if ($markStale && $provider === 'osm' && $seenOsmKeys !== []) {
                $counters['stale_marked'] = $this->osmImports->markMissingRecordsStale(
                    $run ?? new OsmImportRun(['id' => 0]),
                    $seenOsmKeys,
                    null,
                    $dryRun
                );
            }

            $durationMs = (int) round((microtime(true) - $startedMicro) * 1000);
            $status = $dryRun ? 'dry-run' : (($counters['failed'] > 0 || $counters['skipped'] > 0) ? 'partial' : 'succeeded');

            $run?->update([
                'status' => $status,
                'counters' => $counters,
                'duration_ms' => $durationMs,
                'error_report' => $errorReport,
                'heartbeat_at' => now(),
                'finished_at' => now(),
            ]);

            if (! $dryRun) {
                Cache::forever('geographic.catalog_revision', (string) Str::uuid());
            }

            return [
                'run_id' => $run?->id,
                'status' => $status,
                'provider' => $provider,
                'duration_ms' => $durationMs,
                'counters' => $counters,
                'error_report' => $errorReport,
            ];
        } catch (Throwable $exception) {
            $durationMs = (int) round((microtime(true) - $startedMicro) * 1000);
            $run?->update([
                'status' => 'failed',
                'counters' => $counters,
                'duration_ms' => $durationMs,
                'error_report' => $errorReport,
                'error' => mb_substr($exception->getMessage(), 0, 500),
                'heartbeat_at' => now(),
                'finished_at' => now(),
            ]);
            throw $exception;
        }
    }

    public function exportErrorReportCsv(OsmImportRun $run): string
    {
        $report = $run->error_report ?? [];
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['category', 'identifier', 'name', 'reason']);

        foreach ($report['errors'] ?? [] as $row) {
            fputcsv($handle, ['error', (string) ($row['index'] ?? $row['line'] ?? ''), (string) ($row['name'] ?? ''), (string) ($row['reason'] ?? '')]);
        }
        foreach ($report['outside_nepal'] ?? [] as $row) {
            fputcsv($handle, ['outside_nepal', (string) ($row['osm'] ?? $row['index'] ?? ''), (string) ($row['name'] ?? ''), (string) ($row['reason'] ?? '')]);
        }
        foreach ($report['skipped_reasons'] ?? [] as $row) {
            fputcsv($handle, ['skipped', (string) ($row['osm'] ?? $row['line'] ?? ''), '', (string) ($row['reason'] ?? '')]);
        }
        foreach ($report['conflicts_queued'] ?? [] as $row) {
            fputcsv($handle, ['conflict_review', (string) ($row['attraction_id'] ?? ''), (string) ($row['field'] ?? ''), (string) ($row['reason'] ?? '')]);
        }
        foreach ($report['deduplicated_cross_representations'] ?? ($report['deduplicated'] ?? []) as $row) {
            fputcsv($handle, ['deduplicated', (string) ($row['incoming'] ?? $row['kept'] ?? ''), (string) ($row['matched_attraction_id'] ?? ''), (string) ($row['confidence'] ?? $row['merged_representation'] ?? '')]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $csv;
    }

    private function parseRecords(string $file, string $provider, array &$counters, array &$errorReport): array
    {
        $raw = file_get_contents($file);
        if ($raw === false) {
            throw new InvalidArgumentException("Unable to read {$file}.");
        }
        $trimmed = ltrim($raw, "\xEF\xBB\xBF \t\r\n");

        // Support JSON array / FeatureCollection OR line-delimited GeoJSONSeq / NDJSON
        if (str_starts_with($trimmed, '[') || (str_starts_with($trimmed, '{') && ! str_contains($trimmed, "\n{"))) {
            $decoded = json_decode($trimmed, true, 64, JSON_THROW_ON_ERROR);
            if (($decoded['type'] ?? null) === 'FeatureCollection' && is_array($decoded['features'] ?? null)) {
                return $this->featuresToRecords($decoded['features'], $counters, $errorReport);
            }
            if (is_array($decoded) && array_is_list($decoded)) {
                return $decoded;
            }
            if (is_array($decoded) && is_array($decoded['records'] ?? null)) {
                return $decoded['records'];
            }
        }

        $records = [];
        foreach (preg_split('/\r?\n/', $trimmed) ?: [] as $lineNo => $line) {
            $line = ltrim($line, "\x1e \t");
            if ($line === '') {
                continue;
            }
            try {
                $item = json_decode($line, true, 64, JSON_THROW_ON_ERROR);
                if (($item['type'] ?? null) === 'Feature') {
                    $converted = $this->featureToRecord($item);
                    if ($converted !== null) {
                        $records[] = $converted;
                    } else {
                        $counters['skipped']++;
                    }
                } elseif (is_array($item)) {
                    $records[] = $item;
                }
            } catch (\JsonException) {
                $counters['failed']++;
                $errorReport['errors'][] = ['index' => $lineNo + 1, 'reason' => 'malformed_json'];
            }
        }

        return $records;
    }

    private function featuresToRecords(array $features, array &$counters, array &$errorReport): array
    {
        $records = [];
        foreach ($features as $idx => $feature) {
            if (! is_array($feature)) {
                $counters['skipped']++;

                continue;
            }
            $converted = $this->featureToRecord($feature);
            if ($converted !== null) {
                $records[] = $converted;
            } else {
                $counters['skipped']++;
                $errorReport['errors'][] = ['index' => $idx, 'reason' => 'irrelevant_or_invalid_geojson_feature'];
            }
        }

        return $records;
    }

    private function featureToRecord(array $feature): ?array
    {
        $properties = $feature['properties'] ?? [];
        $tags = is_array($properties['tags'] ?? null) ? $properties['tags'] : $properties;
        $cat = $this->categoryMapper->map($tags);
        if ($cat === null) {
            return null;
        }
        $point = $this->geometry->representative($feature['geometry'] ?? []);

        $osmType = $properties['@type'] ?? $properties['osm_type'] ?? null;
        $osmId = $properties['@id'] ?? $properties['osm_id'] ?? null;
        if ($osmType === null && is_string($feature['id'] ?? null) && preg_match('#^(node|way|relation)/(\d+)$#', $feature['id'], $m)) {
            [, $osmType, $osmId] = $m;
        }

        return [
            'osm_type' => $osmType,
            'osm_id' => $osmId ? (int) $osmId : null,
            'wikidata_id' => $tags['wikidata'] ?? null,
            'geonames_id' => isset($tags['geonames:id']) && ctype_digit((string) $tags['geonames:id']) ? (int) $tags['geonames:id'] : null,
            'name' => $tags['name:en'] ?? $tags['name'] ?? null,
            'local_name' => $tags['name:ne'] ?? null,
            'aliases' => array_values(array_filter([$tags['alt_name'] ?? null, $tags['name'] ?? null, $tags['name:en'] ?? null, $tags['name:ne'] ?? null])),
            'category_slug' => $cat['slug'],
            'category_name' => config('osm-import.categories.'.$cat['slug'].'.name', Str::title(str_replace('_', ' ', $cat['slug']))),
            'place_type' => $cat['subcategory'],
            'subcategory' => $cat['subcategory'],
            'latitude' => $point['latitude'],
            'longitude' => $point['longitude'],
            'coordinate_source' => $point['source'],
            'geometry_type' => $feature['geometry']['type'] ?? 'Point',
            'geometry_json' => $feature['geometry'] ?? null,
            'description' => $tags['description'] ?? null,
            'opening_hours' => $tags['opening_hours'] ?? null,
            'website' => $tags['website'] ?? $tags['contact:website'] ?? null,
            'phone' => $tags['phone'] ?? $tags['contact:phone'] ?? null,
            'source_url' => $osmType && $osmId ? "https://www.openstreetmap.org/{$osmType}/{$osmId}" : null,
            'source_license' => 'ODbL-1.0',
            'osm_tags' => $tags,
        ];
    }

    private function resolveDestination(array $record, float $lat, float $lng, $activeDestinations): ?Destination
    {
        if (! empty($record['destination_id'])) {
            return $activeDestinations->firstWhere('id', (int) $record['destination_id']);
        }
        if (! empty($record['destination_slug'])) {
            return $activeDestinations->firstWhere('slug', $record['destination_slug']);
        }
        if (! empty($record['destination_name'])) {
            $norm = $this->normalizer->transliterationKey((string) $record['destination_name']);
            $byName = $activeDestinations->first(fn (Destination $d) => $this->normalizer->transliterationKey($d->name) === $norm);
            if ($byName) {
                return $byName;
            }
        }

        // Nearest active Nepal destination within 25km
        $best = null;
        $bestDist = 25001.0;
        foreach ($activeDestinations as $dest) {
            if ($dest->latitude === null || $dest->longitude === null) {
                continue;
            }
            $meters = Haversine::meters($lat, $lng, (float) $dest->latitude, (float) $dest->longitude);
            if ($meters < $bestDist) {
                $bestDist = $meters;
                $best = $dest;
            }
        }

        return $best;
    }

    private function findExistingAttraction(array $record, int $destinationId, float $lat, float $lng): ?Attraction
    {
        if (! empty($record['osm_type']) && ! empty($record['osm_id'])) {
            $byOsm = Attraction::where('osm_type', $record['osm_type'])->where('osm_id', (int) $record['osm_id'])->first();
            if ($byOsm) {
                return $byOsm;
            }
        }
        if (! empty($record['wikidata_id'])) {
            $byWiki = Attraction::where('wikidata_id', $record['wikidata_id'])->first();
            if ($byWiki) {
                return $byWiki;
            }
        }
        if (! empty($record['geonames_id'])) {
            $byGeo = Attraction::where('geonames_id', (int) $record['geonames_id'])->first();
            if ($byGeo) {
                return $byGeo;
            }
        }
        if (! empty($record['official_source_id'])) {
            $byOff = Attraction::where('official_source_id', $record['official_source_id'])->first();
            if ($byOff) {
                return $byOff;
            }
        }

        $candidates = Attraction::with(['aliases', 'category'])
            ->where('destination_id', $destinationId)
            ->whereNull('merged_into_attraction_id')
            ->get();

        foreach ($candidates as $candidate) {
            $assessment = $this->matcher->compare($candidate, $record + ['entity_kind' => 'attraction', 'latitude' => $lat, 'longitude' => $lng]);
            if ($assessment['can_auto_merge']) {
                return $candidate;
            }
        }

        return null;
    }

    private function persistNormalizedRecord(
        array $record,
        Destination $destination,
        string $provider,
        OsmImportRun $run,
        ?User $actor,
        array &$counters,
        array &$errorReport
    ): void {
        DB::transaction(function () use ($record, $destination, $provider, $run, $actor, &$counters, &$errorReport): void {
            $lat = (float) $record['latitude'];
            $lng = (float) $record['longitude'];
            $name = $this->normalizer->canonicalName((string) $record['name']);

            $categoryId = null;
            if (! empty($record['category_slug'])) {
                $cat = AttractionCategory::firstOrCreate(
                    ['slug' => $record['category_slug']],
                    ['name' => $record['category_name'] ?? Str::title(str_replace(['-', '_'], ' ', $record['category_slug'])), 'is_active' => true]
                );
                $categoryId = $cat->id;
            }

            $existing = $this->findExistingAttraction($record, $destination->id, $lat, $lng);
            $meta = [
                'provider' => $provider,
                'source_url' => $record['source_url'] ?? null,
                'source_identifier' => $record['official_source_id'] ?? ($record['wikidata_id'] ?? (($record['osm_type'] ?? null) ? $record['osm_type'].'/'.$record['osm_id'] : null)),
                'retrieved_at' => now(),
                'source_license' => $record['source_license'] ?? (SourcePrecedenceService::DEFAULT_LICENSES[$provider] ?? null),
                'data_version' => $record['data_version'] ?? $run->snapshot_version,
                'import_batch_id' => $run->id,
                'confidence_score' => $record['confidence_score'] ?? null,
            ];

            if ($existing === null) {
                $baseSlug = $this->normalizer->slug($name);
                $slug = $baseSlug;
                for ($i = 2; Attraction::where('destination_id', $destination->id)->where('slug', $slug)->exists(); $i++) {
                    $slug = Str::limit($baseSlug, 180, '').'-'.$i;
                }

                $attraction = Attraction::create([
                    'destination_id' => $destination->id,
                    'category_id' => $categoryId,
                    'name' => $name,
                    'canonical_name' => $name,
                    'local_name' => $record['local_name'] ?? null,
                    'slug' => $slug,
                    'place_type' => $record['place_type'] ?? ($record['category_slug'] ?? 'attraction'),
                    'subcategory' => $record['subcategory'] ?? null,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'geometry_type' => $record['geometry_type'] ?? 'Point',
                    'geometry_json' => $record['geometry_json'] ?? null,
                    'coordinate_source' => $record['coordinate_source'] ?? ($provider === 'official_authority' ? 'administrator' : 'osm_point'),
                    'description' => $record['description'] ?? null,
                    'short_description' => $record['short_description'] ?? null,
                    'visitor_notes' => $record['visitor_notes'] ?? null,
                    'opening_hours' => $record['opening_hours'] ?? null,
                    'entrance_fee' => $record['entrance_fee'] ?? null,
                    'nepali_entrance_fee' => $record['nepali_entrance_fee'] ?? null,
                    'fee_currency' => $provider === 'wikidata' ? null : ($record['fee_currency'] ?? 'NPR'),
                    'fee_basis' => $record['fee_basis'] ?? null,
                    'website' => $record['website'] ?? null,
                    'wikipedia' => $record['wikipedia'] ?? null,
                    'commons_image_url' => $record['commons_image_url'] ?? null,
                    'phone' => $record['phone'] ?? null,
                    'email' => $record['email'] ?? null,
                    'accessibility_notes' => $record['accessibility_notes'] ?? null,
                    'osm_type' => $record['osm_type'] ?? null,
                    'osm_id' => $record['osm_id'] ?? null,
                    'wikidata_id' => $record['wikidata_id'] ?? null,
                    'geonames_id' => $record['geonames_id'] ?? null,
                    'official_source_id' => $record['official_source_id'] ?? null,
                    'ntb_reference' => $record['ntb_reference'] ?? null,
                    'source_provider' => $provider,
                    'data_source' => $provider,
                    'source_url' => $record['source_url'] ?? null,
                    'source_license' => $meta['source_license'],
                    'import_batch_id' => $run->id,
                    'first_seen_at' => now(),
                    'last_seen_at' => now(),
                    'last_synced_at' => now(),
                    'osm_tags' => $record['osm_tags'] ?? null,
                    'verification_status' => $provider === 'wikidata' ? 'needs_review' : 'unverified',
                    'readiness_status' => $provider === 'wikidata' ? 'needs_review' : 'imported',
                    'hours_status' => 'unknown',
                    'is_active' => true,
                ]);

                // Record provenance for populated fields
                foreach (['name', 'local_name', 'latitude', 'longitude', 'description', 'opening_hours', 'entrance_fee', 'nepali_entrance_fee', 'website', 'wikipedia', 'commons_image_url', 'phone', 'wikidata_id', 'geonames_id'] as $field) {
                    if ($attraction->getAttribute($field) !== null && $attraction->getAttribute($field) !== '') {
                        $this->precedence->applyFieldUpdate($attraction, $field, $attraction->getAttribute($field), $meta, $actor);
                    }
                }

                // Store aliases & transliterations
                $this->syncAliases($attraction, $record, $provider);

                // Flag possible / conflicting duplicates in same destination
                $others = Attraction::with(['aliases', 'category'])
                    ->where('destination_id', $destination->id)
                    ->where('id', '!=', $attraction->id)
                    ->whereNull('merged_into_attraction_id')
                    ->get();
                foreach ($others as $other) {
                    $assessment = $this->matcher->compare($other, $attraction);
                    if (in_array($assessment['confidence_level'], ['possible_match', 'conflict_requires_review', 'strong_match'], true)) {
                        PlaceDuplicateCandidate::firstOrCreate(
                            [
                                'left_type' => 'attraction',
                                'left_id' => min($other->id, $attraction->id),
                                'right_type' => 'attraction',
                                'right_id' => max($other->id, $attraction->id),
                            ],
                            [
                                'confidence_level' => $assessment['confidence_level'],
                                'match_score' => $assessment['match_score'],
                                'distance_meters' => $assessment['distance_meters'],
                                'match_signals' => $assessment['signals'],
                                'blocking_reasons' => $assessment['blocking_reasons'],
                                'status' => 'pending',
                            ]
                        );
                    }
                }

                $this->scores->refreshAttraction($attraction);
                $counters['created']++;

                return;
            }

            // Update existing attraction via explicit SourcePrecedenceService!
            if ($provider === 'wikidata') {
                $counters['duplicate_candidates']++;
            }
            if ($existing->osm_type && ! empty($record['osm_type']) && ($existing->osm_type !== $record['osm_type'] || (int) $existing->osm_id !== (int) $record['osm_id'])) {
                $counters['deduplicated']++;
                $errorReport['deduplicated'][] = [
                    'incoming' => $record['osm_type'].':'.$record['osm_id'],
                    'matched_attraction_id' => $existing->id,
                    'confidence' => 'cross_representation',
                ];
            }

            $fieldsToSync = array_filter([
                'name' => $name,
                'local_name' => $record['local_name'] ?? null,
                'description' => $record['description'] ?? null,
                'short_description' => $record['short_description'] ?? null,
                'visitor_notes' => $record['visitor_notes'] ?? null,
                'opening_hours' => $record['opening_hours'] ?? null,
                'entrance_fee' => $record['entrance_fee'] ?? null,
                'nepali_entrance_fee' => $record['nepali_entrance_fee'] ?? null,
                'fee_currency' => $record['fee_currency'] ?? null,
                'fee_basis' => $record['fee_basis'] ?? null,
                'website' => $record['website'] ?? null,
                'wikipedia' => $record['wikipedia'] ?? null,
                'commons_image_url' => $record['commons_image_url'] ?? null,
                'phone' => $record['phone'] ?? null,
                'email' => $record['email'] ?? null,
                'accessibility_notes' => $record['accessibility_notes'] ?? null,
                'latitude' => $lat,
                'longitude' => $lng,
                'wikidata_id' => $record['wikidata_id'] ?? null,
                'geonames_id' => $record['geonames_id'] ?? null,
                'official_source_id' => $record['official_source_id'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');

            $hadProtection = false;
            foreach ($fieldsToSync as $field => $val) {
                $outcome = $this->precedence->applyFieldUpdate($existing, $field, $val, $meta, $actor);
                if (! $outcome['applied']) {
                    $hadProtection = true;
                    $counters['review_tasks']++;
                    $errorReport['conflicts_queued'][] = [
                        'attraction_id' => $existing->id,
                        'field' => $field,
                        'reason' => $outcome['reason'],
                    ];
                }
            }

            $existing->forceFill([
                'last_seen_at' => now(),
                'last_synced_at' => now(),
                'import_batch_id' => $run->id,
                'is_stale' => false,
                'stale_detected_at' => null,
            ])->save();

            $this->syncAliases($existing, $record, $provider);
            $this->scores->refreshAttraction($existing);
            $counters['updated']++;
            if ($hadProtection) {
                $counters['protected']++;
            }
        });
    }

    private function syncAliases(Attraction $attraction, array $record, string $provider): void
    {
        $aliases = array_merge($record['aliases'] ?? [], [$record['local_name'] ?? null]);
        foreach (array_filter(array_unique($aliases)) as $alias) {
            if (strcasecmp($alias, $attraction->name) === 0) {
                continue;
            }
            $type = $this->normalizer->containsDevanagari((string) $alias) ? 'local' : 'alternate';
            PlaceAlias::firstOrCreate(
                [
                    'entity_type' => 'attraction',
                    'entity_id' => $attraction->id,
                    'normalized_alias' => $this->normalizer->normalizeForComparison($alias),
                    'alias_type' => $type,
                ],
                [
                    'alias' => $alias,
                    'locale' => $type === 'local' ? 'ne' : null,
                    'source_provider' => $provider,
                    'is_reviewed' => false,
                ]
            );
        }
    }
}
