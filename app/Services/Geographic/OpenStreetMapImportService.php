<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use App\Jobs\ImportOsmPlacesJob;
use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\OsmImportRun;
use App\Models\PlaceDuplicateCandidate;
use App\Models\PlaceReviewTask;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class OpenStreetMapImportService
{
    private const IMPORT_FIELDS = ['name', 'category_id', 'place_type', 'subcategory', 'latitude', 'longitude', 'coordinate_source', 'address', 'opening_hours', 'website', 'phone', 'wikidata_id', 'wikipedia'];

    public function __construct(
        private OverpassService $overpass,
        private OsmTagNormalizer $normalizer,
        private GeocodingService $geocoder,
        private ?PlaceNameNormalizer $nameNormalizer = null,
        private ?PlaceMatchingService $matcher = null,
        private ?SourcePrecedenceService $precedence = null,
        private ?NepalBoundaryValidator $boundary = null,
    ) {
        $this->nameNormalizer ??= new PlaceNameNormalizer;
        $this->matcher ??= new PlaceMatchingService($this->nameNormalizer);
        $this->precedence ??= new SourcePrecedenceService;
        $this->boundary ??= new NepalBoundaryValidator;
    }

    public function prepare(array $options): array
    {
        $type = $options['scope_type'] ?? (! empty($options['city']) ? 'city' : (! empty($options['area_id']) ? 'area' : (! empty($options['bbox']) ? 'bbox' : 'radius')));
        $data = Validator::make($options + ['scope_type' => $type, 'operation' => 'import', 'country' => 'NP'], [
            'scope_type' => ['required', Rule::in(['city', 'radius', 'bbox', 'area'])],
            'operation' => ['required', Rule::in(['import', 'sync'])],
            'destination_id' => ['nullable', 'integer', Rule::exists('destinations', 'id')->where('is_active', true)],
            'city' => ['nullable', 'string', 'min:2', 'max:150', 'required_if:scope_type,city'],
            'country' => ['required', 'string', 'size:2', 'alpha'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_if:scope_type,radius'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_if:scope_type,radius'],
            'radius' => ['nullable', 'integer', 'min:1', 'max:'.config('geographic.max_radius_meters', 25000)],
            'bbox' => ['nullable', 'required_if:scope_type,bbox'],
            'area_id' => ['nullable', 'integer', 'min:1', 'max:4294967295', 'required_if:scope_type,area'],
            'categories' => ['sometimes', 'array', 'max:20'],
            'categories.*' => ['string', 'distinct', Rule::in(array_keys(config('geographic.categories', [])))],
        ])->validate();
        $provided = fn (string $key): bool => array_key_exists($key, $options) && $options[$key] !== null && $options[$key] !== '';
        $conflicting = match ($type) {
            'city' => $provided('bbox') || $provided('area_id') || $provided('lat') || $provided('lng'),
            'radius' => $provided('bbox') || $provided('area_id') || $provided('city'),
            'bbox' => $provided('area_id') || $provided('city') || $provided('lat') || $provided('lng'),
            'area' => $provided('city') || ($provided('bbox') && ($provided('lat') || $provided('lng'))),
        };
        if ($conflicting) {
            $this->invalid('scope_type', 'Choose exactly one primary geographic scope. Area scopes may intersect one bounded region.');
        }
        if ($type === 'area' && $provided('lat') !== $provided('lng')) {
            $this->invalid('lat', 'Supply both center coordinates for an administrative area.');
        }
        $radius = (int) ($data['radius'] ?? 5000);
        $destination = isset($data['destination_id']) ? Destination::findOrFail($data['destination_id']) : null;
        if ($type === 'city' && $destination !== null && mb_strtolower(trim($data['city'])) !== mb_strtolower(trim($destination->name))) {
            if (! str_starts_with((string) $destination->source_url, 'https://www.openstreetmap.org/')) {
                $this->invalid('city', 'The city does not match the selected destination. Use its displayed name or select the correct destination.');
            }
            $resolved = $this->cityCandidates($data['city'], $data['country']);
            if (count($resolved) !== 1 || $destination->source_url !== 'https://www.openstreetmap.org/'.$resolved[0]['osm_type'].'/'.$resolved[0]['osm_id']) {
                $this->invalid('city', 'The resolved city does not match the selected destination. Select the correct destination.');
            }
        }
        $scope = ['scope_type' => $type, 'operation' => $data['operation'], 'categories' => array_values($data['categories'] ?? []), 'destination_id' => $destination?->id, 'query' => [], 'mark_stale' => (bool) ($options['mark_stale'] ?? false)];
        sort($scope['categories']);
        if ($type === 'city') {
            if ($destination === null) {
                $matches = Destination::where('is_active', true)->where('country_code', strtoupper($data['country']))->where('name', $data['city'])->get();
                if ($matches->count() > 1) {
                    $this->invalid('city', 'Several destinations match this city. Select an explicit destination.');
                }
                $destination = $matches->first();
            }
            if ($destination !== null) {
                if ($destination->latitude === null || $destination->longitude === null) {
                    $this->invalid('destination_id', 'This destination needs a verified coordinate pair before a city import.');
                }
                $scope['destination_id'] = $destination->id;
                $scope['query'] = ['lat' => (float) $destination->latitude, 'lng' => (float) $destination->longitude, 'radius' => $radius];
                $scope['label'] = $destination->name.' (within '.$radius.' m of its center)';
            } else {
                $matches = $this->cityCandidates($data['city'], $data['country']);
                if (count($matches) !== 1) {
                    $this->invalid('city', 'The city could not be resolved uniquely. Create/select a destination or use an explicit geographic area.');
                }
                $place = $matches[0];
                $name = $place['address']['city'] ?? $place['address']['town'] ?? $place['address']['village'] ?? $place['address']['municipality'] ?? $place['address']['district'] ?? $place['address']['county'] ?? $data['city'];
                $scope['destination_data'] = ['name' => mb_substr($name, 0, 150), 'destination_type' => $this->resolvedDestinationType($place), 'country_code' => strtoupper($data['country']), 'latitude' => $place['latitude'], 'longitude' => $place['longitude'], 'verification_source' => 'OpenStreetMap / Nominatim (unverified)', 'source_url' => 'https://www.openstreetmap.org/'.$place['osm_type'].'/'.$place['osm_id']];
                $scope['query'] = ['lat' => $place['latitude'], 'lng' => $place['longitude'], 'radius' => $radius];
                $scope['label'] = $place['name'].' (within '.$radius.' m of its center)';
            }
        } else {
            if ($destination === null) {
                $this->invalid('destination_id', 'Select a destination (--destination) for coordinate, bounding-box or administrative-area imports.');
            }
            $scope['label'] = $destination->name;
            if ($type === 'bbox' || ($type === 'area' && ! empty($data['bbox']))) {
                $scope['query']['bbox'] = $this->bbox($data['bbox']);
            } elseif ($type === 'radius') {
                $scope['query'] = ['lat' => (float) $data['lat'], 'lng' => (float) $data['lng'], 'radius' => $radius];
            } else {
                $lat = $data['lat'] ?? $destination->latitude;
                $lng = $data['lng'] ?? $destination->longitude;
                if ($lat === null || $lng === null) {
                    $this->invalid('area_id', 'Administrative areas require a bounded bbox or a destination center and radius.');
                }
                Haversine::validate((float) $lat, (float) $lng);
                $scope['query'] = ['lat' => (float) $lat, 'lng' => (float) $lng, 'radius' => $radius];
            }
            if ($type === 'area') {
                $scope['query']['area'] = (int) $data['area_id'];
                $scope['label'] .= ' (administrative area intersected with selected bounded region)';
            }
        }

        return $scope;
    }

    public function preview(array $scope): array
    {
        [$places, $counters] = $this->normalized($scope);
        foreach (array_chunk($places, 200) as $chunk) {
            $existingPlaces = Attraction::whereIn('osm_type', array_column($chunk, 'osm_type'))->whereIn('osm_id', array_column($chunk, 'osm_id'))->get()->keyBy(fn ($place) => $place->osm_type.':'.$place->osm_id);
            foreach ($chunk as $place) {
                $existing = $existingPlaces->get($place['osm_type'].':'.$place['osm_id']);
                $counters[$existing ? 'updated' : 'created']++;
                if ($existing && $this->protectedFields($existing) !== []) {
                    $counters['protected']++;
                }
            }
        }

        return ['dry_run' => true, 'scope' => $scope, 'counters' => $counters];
    }

    public function start(array $scope, ?User $actor = null, bool $queued = true): OsmImportRun
    {
        if (($scope['source'] ?? null) === 'pbf') {
            throw new GeographicException('Resume PBF imports with osm:import-pbf from the console.', 422);
        }
        if ($actor !== null && (! $actor->is_active || ! $actor->hasRole('admin'))) {
            abort(403);
        }
        $fingerprint = hash('sha256', json_encode($scope, JSON_THROW_ON_ERROR));
        $lock = Cache::lock('geographic:import:start:'.$fingerprint, 10);
        if (! $lock->get()) {
            throw new GeographicException('This geographic import is already being prepared.', 409);
        }
        try {
            OsmImportRun::where('fingerprint', $fingerprint)->whereIn('status', ['running', 'retrying'])
                ->where('heartbeat_at', '<', now()->subMinutes(3))->get()->each(function (OsmImportRun $stale): void {
                    $committed = ($stale->counters['created'] ?? 0) + ($stale->counters['updated'] ?? 0);
                    $stale->update(['status' => $committed > 0 ? 'partial' : 'failed', 'error' => 'The worker heartbeat expired. A new bounded run can safely retry this scope.', 'finished_at' => now()]);
                });
            $existing = OsmImportRun::where('fingerprint', $fingerprint)->whereIn('status', ['queued', 'running', 'retrying'])->first();
            if ($existing !== null) {
                return $existing;
            }
            $run = DB::transaction(function () use ($scope, $actor, $fingerprint, $queued): OsmImportRun {
                $destinationId = $scope['destination_id'] ?? null;
                if ($destinationId === null) {
                    $data = $scope['destination_data'] ?? null;
                    if (! is_array($data)) {
                        $this->invalid('destination_id', 'Import scope has no resolved destination.');
                    }
                    $slug = ($this->nameNormalizer->slug($data['name'], 'destination')).'-'.strtolower($data['country_code']).'-'.substr(hash('sha256', $data['source_url']), 0, 12);
                    $destination = Destination::where('source_url', $data['source_url'])->orWhere('slug', $slug)->first();
                    if ($destination !== null && (abs((float) $destination->latitude - $data['latitude']) > 0.001 || abs((float) $destination->longitude - $data['longitude']) > 0.001)) {
                        $this->invalid('destination_id', 'A destination slug already exists with different coordinates. Select it explicitly or create a reviewed destination.');
                    }
                    $destination ??= Destination::create($data + ['slug' => $slug, 'is_active' => true]);
                    $destinationId = $destination->id;
                }
                if (! Destination::whereKey($destinationId)->where('is_active', true)->exists()) {
                    $this->invalid('destination_id', 'The selected destination is inactive or missing.');
                }
                $run = OsmImportRun::create([
                    'requested_by_user_id' => $actor?->id,
                    'destination_id' => $destinationId,
                    'operation' => $scope['operation'] ?? 'import',
                    'scope' => array_replace($scope, ['destination_id' => $destinationId]),
                    'fingerprint' => $fingerprint,
                    'status' => 'queued',
                    'counters' => $this->counters(),
                    'source_provider' => 'osm',
                ]);
                if ($actor !== null) {
                    DB::table('admin_activity_logs')->insert(['admin_user_id' => $actor->id, 'action' => 'osm.import.queued', 'entity_type' => 'osm_import_run', 'entity_id' => $run->id, 'created_at' => now()]);
                }
                if ($queued) {
                    ImportOsmPlacesJob::dispatch($run->id)->afterCommit();
                }

                return $run;
            });
        } finally {
            $lock->release();
        }
        if (! $queued) {
            $this->execute($run);
            $run->refresh();
        }

        return $run;
    }

    public function execute(OsmImportRun $run): array
    {
        if (($run->scope['source'] ?? null) === 'pbf') {
            throw new GeographicException('Resume PBF imports with osm:import-pbf from the console.', 422);
        }
        $lock = Cache::lock('geographic:import:execution', 80);
        if (! $lock->get()) {
            throw new GeographicException('Another import is running. This import will retry.', 429, 10);
        }
        $mysqlLockWait = null;
        $started = microtime(true);
        try {
            if (DB::getDriverName() === 'mysql') {
                $mysqlLockWait = (int) DB::scalar('SELECT @@SESSION.innodb_lock_wait_timeout');
                DB::statement('SET SESSION innodb_lock_wait_timeout = 5');
            }
            $run->refresh();
            if ($run->status === 'succeeded') {
                return $run->counters;
            }
            $run->update(['status' => 'running', 'attempts' => $run->attempts + 1, 'started_at' => $run->started_at ?? now(), 'heartbeat_at' => now(), 'finished_at' => null, 'error' => null]);
            [$places, $counters, $errorEntries] = $this->normalizedWithDiagnostics($run->scope);
            $seenKeys = [];
            foreach (array_chunk($places, 200) as $chunk) {
                if (microtime(true) - $started > 65) {
                    throw new GeographicException('This import reached its processing time limit. Retry with a smaller scope.');
                }
                foreach ($chunk as $item) {
                    $seenKeys[] = $item['osm_type'].':'.$item['osm_id'];
                }
                $this->persistBatch($run, $chunk, $counters, $run->destination_id, $errorEntries);
            }
            if (($run->scope['mark_stale'] ?? false) === true && $seenKeys !== []) {
                $staleCount = $this->markMissingRecordsStale($run, $seenKeys, $run->destination_id);
                $errorEntries['stale_marked'] = $staleCount;
            }
            $durationMs = (int) round((microtime(true) - $started) * 1000);
            $run->update([
                'status' => $counters['skipped'] > 0 ? 'partial' : 'succeeded',
                'counters' => $counters,
                'duration_ms' => $durationMs,
                'source_timestamp' => now(),
                'error_report' => $errorEntries,
                'heartbeat_at' => now(),
                'finished_at' => now(),
            ]);

            return $counters;
        } catch (Throwable $exception) {
            $run->refresh();
            $committed = ($run->counters['created'] ?? 0) + ($run->counters['updated'] ?? 0);
            $failureCounters = $run->counters ?? $this->counters();
            $failureCounters['failed'] = ($failureCounters['failed'] ?? 0) + 1;
            $durationMs = (int) round((microtime(true) - $started) * 1000);
            $run->update([
                'status' => $committed > 0 ? 'partial' : 'failed',
                'counters' => $failureCounters,
                'duration_ms' => $durationMs,
                'error' => $exception instanceof GeographicException || $exception instanceof ValidationException ? mb_substr($exception->getMessage(), 0, 500) : 'Import could not finish. Review the application log and retry the bounded scope.',
                'heartbeat_at' => now(),
                'finished_at' => now(),
            ]);
            report($exception);

            throw $exception;
        } finally {
            if ($mysqlLockWait !== null) {
                DB::statement('SET SESSION innodb_lock_wait_timeout = '.max(1, $mysqlLockWait));
            }
            $lock->release();
        }
    }

    /** Shared persistence for bounded Overpass batches and streamed local PBF batches. */
    public function persistBatch(OsmImportRun $run, array $chunk, array &$counters, int $destinationId, array &$diagnostics = []): void
    {
        if (count($chunk) > 200) {
            throw new GeographicException('Persistence batches cannot exceed 200 places.', 422);
        }
        $categoryIds = [];
        DB::transaction(function () use ($run, $chunk, &$counters, &$categoryIds, $destinationId, &$diagnostics): void {
            $inserts = [];
            $existingPlaces = Attraction::whereIn('osm_type', array_column($chunk, 'osm_type'))
                ->whereIn('osm_id', array_column($chunk, 'osm_id'))
                ->lockForUpdate()
                ->get()
                ->keyBy(fn ($place) => $place->osm_type.':'.$place->osm_id);

            $destExisting = Attraction::with(['aliases', 'category'])
                ->where('destination_id', $destinationId)
                ->whereNull('merged_into_attraction_id')
                ->get();

            foreach ($chunk as $place) {
                if (! isset($categoryIds[$place['category_slug']])) {
                    $category = AttractionCategory::where('slug', $place['category_slug'])->orWhere('name', $place['category_name'])->first();
                    $category ??= AttractionCategory::create(['slug' => $place['category_slug'], 'name' => $place['category_name'], 'is_active' => true]);
                    $categoryIds[$place['category_slug']] = $category->id;
                }
                $categoryId = $categoryIds[$place['category_slug']];
                $place['category_id'] = $categoryId;
                $place['osm_snapshot']['category_id'] = $categoryId;

                $existing = $existingPlaces->get($place['osm_type'].':'.$place['osm_id']);

                // Cross-representation (node vs way vs relation) deduplication
                if ($existing === null) {
                    $matched = $this->findCrossRepresentationMatch($place, $destExisting, $place['category_slug']);
                    if ($matched !== null && $matched['action'] === 'deduplicate') {
                        /** @var Attraction $target */
                        $target = $matched['target'];
                        $snap = $target->osm_snapshot ?? [];
                        $alts = $snap['alternate_osm_identities'] ?? [];
                        $altKey = $place['osm_type'].':'.$place['osm_id'];
                        if (! in_array($altKey, $alts, true)) {
                            $alts[] = $altKey;
                        }
                        $snap['alternate_osm_identities'] = $alts;
                        $target->forceFill([
                            'osm_snapshot' => $snap,
                            'last_seen_at' => $place['last_synced_at'],
                            'is_stale' => false,
                        ])->save();
                        $diagnostics['deduplicated_cross_representations'][] = [
                            'incoming' => $altKey,
                            'matched_attraction_id' => $target->id,
                            'confidence' => $matched['assessment']['confidence_level'],
                        ];
                        $counters['updated']++;

                        continue;
                    }
                }

                unset($place['category_slug'], $place['category_name']);

                $boundaryCheck = $this->boundary->validate((float) $place['latitude'], (float) $place['longitude']);
                if (! $boundaryCheck['in_nepal']) {
                    $diagnostics['outside_nepal'][] = [
                        'osm' => $place['osm_type'].':'.$place['osm_id'],
                        'name' => $place['name'],
                        'reason' => $boundaryCheck['reason'],
                    ];
                }

                if ($existing === null) {
                    $slugBase = $this->nameNormalizer->slug($place['name']);
                    $place += [
                        'destination_id' => $destinationId,
                        'canonical_name' => $this->nameNormalizer->canonicalName($place['name']),
                        'normalized_name' => $this->nameNormalizer->normalizeForComparison($place['name']),
                        'slug' => mb_substr($slugBase, 0, 155).'-'.$place['osm_type'].'-'.$place['osm_id'],
                        'verification_status' => 'unverified',
                        'readiness_status' => 'imported',
                        'source_license' => 'ODbL-1.0',
                        'import_batch_id' => $run->id,
                        'first_seen_at' => $place['last_synced_at'],
                        'last_seen_at' => $place['last_synced_at'],
                        'is_active' => true,
                        'curated_fields' => [],
                    ];
                    $model = new Attraction($place);
                    $model->setCreatedAt(now());
                    $model->setUpdatedAt(now());
                    $inserts[] = $model->getAttributes();
                    $counters['created']++;
                } else {
                    $protected = $this->protectedFields($existing);
                    foreach (self::IMPORT_FIELDS as $field) {
                        $incomingVal = $place[$field] ?? null;
                        $isMissingName = $field === 'name' && ($place['osm_snapshot']['missing_name'] ?? false);
                        if (in_array($field, $protected, true)) {
                            if ($incomingVal !== null && $incomingVal !== '' && ! $isMissingName && (string) $existing->getAttribute($field) !== (string) $incomingVal) {
                                $this->precedence->applyFieldUpdate($existing, $field, $incomingVal, [
                                    'provider' => 'osm',
                                    'source_url' => $place['source_url'] ?? null,
                                    'source_identifier' => $place['osm_type'].'/'.$place['osm_id'],
                                    'source_license' => 'ODbL-1.0',
                                    'import_batch_id' => $run->id,
                                    'retrieved_at' => $place['last_synced_at'],
                                ]);
                            }

                            continue;
                        }
                        if ($incomingVal !== null && ! $isMissingName) {
                            $existing->setAttribute($field, $incomingVal);
                        }
                    }
                    $existing->fill([
                        'osm_tags' => $place['osm_tags'],
                        'osm_snapshot' => $place['osm_snapshot'],
                        'last_synced_at' => $place['last_synced_at'],
                        'last_seen_at' => $place['last_synced_at'],
                        'import_batch_id' => $run->id,
                        'source_license' => $existing->source_license ?? 'ODbL-1.0',
                        'is_stale' => false,
                        'stale_detected_at' => null,
                        'curated_fields' => $protected,
                    ])->save();
                    $counters['updated']++;
                    if ($protected !== []) {
                        $counters['protected']++;
                    }
                }
            }
            if ($inserts !== []) {
                // Unique OSM identity is the concurrency backstop; only importer-owned fields may update.
                Attraction::upsert($inserts, ['osm_type', 'osm_id'], ['osm_tags', 'osm_snapshot', 'last_synced_at', 'last_seen_at', 'import_batch_id', 'updated_at']);

                if ($destExisting->isNotEmpty()) {
                    $createdRows = Attraction::with(['aliases', 'category'])
                        ->whereIn('osm_type', array_column($inserts, 'osm_type'))
                        ->whereIn('osm_id', array_column($inserts, 'osm_id'))
                        ->get();
                    foreach ($createdRows as $createdPlace) {
                        foreach ($destExisting as $existingPlace) {
                            if ($createdPlace->id === $existingPlace->id) {
                                continue;
                            }
                            $assessment = $this->matcher->compare($existingPlace, $createdPlace);
                            if (in_array($assessment['confidence_level'], ['possible_match', 'conflict_requires_review', 'strong_match', 'exact_match'], true)) {
                                $leftId = min($existingPlace->id, $createdPlace->id);
                                $rightId = max($existingPlace->id, $createdPlace->id);
                                PlaceDuplicateCandidate::firstOrCreate(
                                    [
                                        'left_type' => 'attraction',
                                        'left_id' => $leftId,
                                        'right_type' => 'attraction',
                                        'right_id' => $rightId,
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
                    }
                }
            }
            $run->update(['counters' => $counters, 'heartbeat_at' => now()]);
        });
        Cache::forever('geographic.catalog_revision', (string) Str::uuid());
    }

    public function markMissingRecordsStale(OsmImportRun $run, array $seenKeys, ?int $destinationId = null, bool $dryRun = false): int
    {
        $seenLookup = array_flip($seenKeys);
        $query = Attraction::query()
            ->where('source_provider', 'osm')
            ->where('is_active', true)
            ->where('is_stale', false)
            ->whereNotIn('readiness_status', ['rejected', 'archived'])
            ->whereNotNull('osm_type')
            ->whereNotNull('osm_id')
            ->when($destinationId !== null, fn ($q) => $q->where('destination_id', $destinationId));

        $marked = 0;
        $query->chunkById(100, function ($rows) use ($seenLookup, $run, $dryRun, &$marked): void {
            foreach ($rows as $attraction) {
                $key = $attraction->osm_type.':'.$attraction->osm_id;
                $alts = $attraction->osm_snapshot['alternate_osm_identities'] ?? [];
                $found = isset($seenLookup[$key]) || collect($alts)->contains(fn ($alt) => isset($seenLookup[$alt]));
                if ($found) {
                    continue;
                }
                $marked++;
                if ($dryRun) {
                    continue;
                }
                $attraction->forceFill([
                    'is_stale' => true,
                    'readiness_status' => 'stale',
                    'stale_detected_at' => now(),
                    'stale_reason' => "Absent from OSM snapshot run #{$run->id}.",
                ])->save();

                PlaceReviewTask::firstOrCreate(
                    [
                        'entity_type' => 'attraction',
                        'entity_id' => $attraction->id,
                        'task_type' => 'stale_record',
                        'status' => 'pending',
                    ],
                    [
                        'import_batch_id' => $run->id,
                        'reason' => "Record absent from newer OSM snapshot (run #{$run->id}); confirm whether closed, relocated, or re-tagged.",
                    ]
                );
            }
        });

        return $marked;
    }

    private function findCrossRepresentationMatch(array $place, $existingAttractions, string $categorySlug): ?array
    {
        if ($this->nameNormalizer->isSyntheticFallbackName($place['name']) && empty($place['wikidata_id'])) {
            return null;
        }

        $candidate = [
            'entity_kind' => 'attraction',
            'name' => $place['name'],
            'category_slug' => $categorySlug,
            'place_type' => $place['place_type'] ?? null,
            'subcategory' => $place['subcategory'] ?? null,
            'latitude' => $place['latitude'],
            'longitude' => $place['longitude'],
            'osm_type' => $place['osm_type'],
            'osm_id' => $place['osm_id'],
            'wikidata_id' => $place['wikidata_id'] ?? null,
            'website' => $place['website'] ?? null,
        ];

        foreach ($existingAttractions as $existing) {
            if ($existing->osm_type === $place['osm_type'] && (int) $existing->osm_id === (int) $place['osm_id']) {
                continue;
            }
            $assessment = $this->matcher->compare($existing, $candidate);
            if ($assessment['can_auto_merge']) {
                return ['action' => 'deduplicate', 'target' => $existing, 'assessment' => $assessment];
            }
        }

        return null;
    }

    private function normalized(array $scope): array
    {
        [$places, $counters] = $this->normalizedWithDiagnostics($scope);

        return [$places, $counters];
    }

    private function normalizedWithDiagnostics(array $scope): array
    {
        $attempts = min(3, max(0, (int) config('geographic.retries', 1))) + 1;
        $requestBudget = max(1, (int) config('geographic.timeout', 20)) * $attempts
            + max(0, (int) config('geographic.retry_delay_ms', 1000)) / 1000 * (2 ** ($attempts - 1) - 1);
        if ($requestBudget > 60) {
            throw new GeographicException('Reduce the geographic provider timeout/retry budget below 60 seconds before running imports.', 422);
        }
        $elements = $this->overpass->fetch($scope['query'], $scope['categories'] ?? []);
        $counters = $this->counters();
        $counters['total'] = count($elements);
        $places = [];
        $diagnostics = ['skipped_reasons' => [], 'deduplicated_cross_representations' => [], 'outside_nepal' => []];

        foreach ($elements as $element) {
            $place = is_array($element) ? $this->normalizer->normalize($element, $scope['categories'] ?? []) : null;
            if ($place === null) {
                $counters['skipped']++;
                $diagnostics['skipped_reasons'][] = [
                    'osm' => ($element['type'] ?? 'unknown').':'.($element['id'] ?? '0'),
                    'reason' => 'irrelevant_or_invalid_element',
                ];

                continue;
            }
            $key = $place['osm_type'].':'.$place['osm_id'];
            if (isset($places[$key])) {
                $counters['skipped']++;

                continue;
            }

            // Deduplicate node/way/relation representing the exact same entity inside this batch
            $duplicateKey = null;
            foreach ($places as $existingKey => $existingPlace) {
                $assessment = $this->matcher->compare(
                    $existingPlace + ['entity_kind' => 'attraction'],
                    $place + ['entity_kind' => 'attraction']
                );
                if ($assessment['can_auto_merge']) {
                    $duplicateKey = $existingKey;
                    break;
                }
            }

            if ($duplicateKey !== null) {
                $existingPlace = $places[$duplicateKey];
                $preferIncoming = $this->geometryPriority($place['osm_type']) > $this->geometryPriority($existingPlace['osm_type']);
                if ($preferIncoming) {
                    $place['osm_snapshot']['alternate_osm_identities'] = array_values(array_unique(array_merge(
                        $existingPlace['osm_snapshot']['alternate_osm_identities'] ?? [],
                        [$duplicateKey]
                    )));
                    unset($places[$duplicateKey]);
                    $places[$key] = $place;
                } else {
                    $places[$duplicateKey]['osm_snapshot']['alternate_osm_identities'] = array_values(array_unique(array_merge(
                        $places[$duplicateKey]['osm_snapshot']['alternate_osm_identities'] ?? [],
                        [$key]
                    )));
                }
                $diagnostics['deduplicated_cross_representations'][] = [
                    'kept' => $preferIncoming ? $key : $duplicateKey,
                    'merged_representation' => $preferIncoming ? $duplicateKey : $key,
                ];

                continue;
            }

            $places[$key] = $place;
        }

        return [array_values($places), $counters, $diagnostics];
    }

    private function geometryPriority(string $osmType): int
    {
        return match ($osmType) {
            'relation' => 3,
            'way' => 2,
            default => 1,
        };
    }

    private function protectedFields(Attraction $existing): array
    {
        $protected = $existing->curated_fields ?? [];
        $legacyOrVerified = $existing->osm_snapshot === null || $existing->verification_status !== 'unverified' || $existing->last_verified_at !== null || $existing->data_source !== 'osm' || $existing->source_provider !== 'osm';
        foreach (self::IMPORT_FIELDS as $field) {
            $value = $existing->getAttribute($field);
            $previous = $existing->osm_snapshot[$field] ?? null;
            $previousWasKnown = $previous !== null && ! ($field === 'name' && ($existing->osm_snapshot['missing_name'] ?? false));
            if ($value !== null && $value !== '' && ($legacyOrVerified || ($previousWasKnown && $value != $previous))) {
                $protected[] = $field;
            }
        }
        // Coordinates and their meaning are protected as a unit.
        if (array_intersect($protected, ['latitude', 'longitude', 'coordinate_source'])) {
            $protected = [...$protected, 'latitude', 'longitude', 'coordinate_source'];
        }

        return array_values(array_unique($protected));
    }

    private function bbox(mixed $input): array
    {
        $parts = is_string($input) ? explode(',', $input) : $input;
        if (! is_array($parts) || count($parts) !== 4 || count(array_filter($parts, 'is_numeric')) !== 4) {
            $this->invalid('bbox', 'Use bounding-box coordinates south,west,north,east.');
        }
        [$south, $west, $north, $east] = array_map('floatval', array_values($parts));
        if ($south < -90 || $north > 90 || $west < -180 || $east > 180 || $south >= $north || $west >= $east || ($north - $south) * ($east - $west) > config('geographic.max_bbox_area', 1)) {
            $this->invalid('bbox', 'Select a valid smaller bounding box (at most one square degree).');
        }

        return [$south, $west, $north, $east];
    }

    private function cityCandidates(string $city, string $country): array
    {
        $places = array_values(array_filter($this->geocoder->search($city, strtolower($country)), fn ($place) => in_array($place['category'] ?? null, ['place', 'boundary'], true)));
        $localities = array_values(array_filter($places, fn ($place) => in_array($this->resolvedDestinationType($place), ['city', 'town', 'village'], true)));

        // Prefer proven localities over enclosing districts; a district-only result remains a district.
        return $localities ?: array_values(array_filter($places, fn ($place) => in_array($this->resolvedDestinationType($place), ['district', 'area'], true)));
    }

    private function resolvedDestinationType(array $place): string
    {
        $type = $place['type'] ?? null;
        if (in_array($type, ['city', 'town', 'village'], true)) {
            return $type;
        }
        $address = $place['address'] ?? [];
        foreach (['city' => 'city', 'town' => 'town', 'village' => 'village', 'municipality' => 'city'] as $key => $localityType) {
            if (! empty($address[$key])) {
                return $localityType;
            }
        }

        return ! empty($address['county'] ?? $address['district'] ?? null) || in_array($type, ['county', 'district'], true) ? 'district' : 'area';
    }

    private function counters(): array
    {
        return ['total' => 0, 'created' => 0, 'updated' => 0, 'protected' => 0, 'skipped' => 0, 'failed' => 0];
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
