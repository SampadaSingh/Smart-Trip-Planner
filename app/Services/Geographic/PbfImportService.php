<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use App\Models\Destination;
use App\Models\OsmImportRun;
use Generator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PbfImportService
{
    public function __construct(
        private OsmTagNormalizer $normalizer,
        private OpenStreetMapImportService $imports,
        private ?PlaceNameNormalizer $nameNormalizer = null,
        private ?NepalBoundaryValidator $boundary = null,
    ) {
        $this->nameNormalizer ??= new PlaceNameNormalizer;
        $this->boundary ??= new NepalBoundaryValidator;
    }

    /** Consume only a completed, private extractor stream. No provider calls occur here. */
    public function import(array $manifest, bool $dryRun = false, ?int $resume = null, bool $markStale = false): array
    {
        if ($dryRun && $resume !== null) {
            throw new GeographicException('Use --dry-run for a fresh preview, or --resume to continue writing an import.', 422);
        }
        $radius = (int) config('osm-pbf.assignment_radius_meters');
        if ($radius < 1 || $radius > 25000 || $manifest['region'] !== 'NP') {
            throw new GeographicException('This importer supports NP with assignment radius 1..25000 meters.', 422);
        }
        if (! hash_equals($manifest['sha256'], hash_file('sha256', $manifest['path']))) {
            throw new GeographicException('The normalized source changed. Prepare the PBF again.', 422);
        }
        $localities = [];
        $footer = null;
        foreach ($this->records($manifest['path']) as $record) {
            if ($record['kind'] === 'footer') {
                $footer = $record;
            } elseif ($record['kind'] === 'locality') {
                $element = $record['element'];
                $name = $element['tags']['name'] ?? $element['tags']['name:en'] ?? null;
                if ($element['type'] !== 'node' || ! is_int($element['id']) || $element['id'] < 1 || ! in_array($element['tags']['place'] ?? null, ['city', 'town', 'village'], true) || ! is_string($name) || trim($name) === '') {
                    throw new GeographicException('Invalid locality in normalized source.', 422);
                }
                Haversine::validate((float) $element['lat'], (float) $element['lon']);
                $localities[$element['id']] = $element;
                if (count($localities) > 50000) {
                    throw new GeographicException('Too many localities for this regional importer.', 422);
                }
            }
        }
        if ($footer === null || $localities === []) {
            throw new GeographicException('A complete extraction with named city/town/village nodes is required.', 422);
        }
        $fingerprint = hash('sha256', json_encode([$manifest['region'], $manifest['sha256'], config('osm-pbf.assignment_radius_meters')], JSON_THROW_ON_ERROR));
        $run = $resume === null ? null : OsmImportRun::findOrFail($resume);
        if ($run && (($run->scope['source'] ?? null) !== 'pbf' || $run->fingerprint !== $fingerprint || $run->status === 'succeeded')) {
            throw new GeographicException('Resume requires an unfinished PBF run with the identical source and assignment radius.', 422);
        }
        $sourceTimestamp = null;
        if (! empty($footer['source_timestamp'])) {
            try {
                $sourceTimestamp = Carbon::parse($footer['source_timestamp']);
            } catch (Throwable) {
                $sourceTimestamp = null;
            }
        }
        if (! $dryRun && ! $run) {
            $run = OsmImportRun::create([
                'operation' => 'import',
                'source_provider' => 'osm',
                'source_timestamp' => $sourceTimestamp,
                'snapshot_version' => $manifest['pbf_sha256'] ?? null,
                'is_dry_run' => false,
                'scope' => [
                    'source' => 'pbf',
                    'manifest' => $manifest,
                    'checkpoint' => 0,
                    'extract_counts' => $footer['counts'],
                    'source_timestamp' => $footer['source_timestamp'] ?? null,
                    'assignment' => 'nearest locality within configured radius (approximate)',
                    'assignment_radius_meters' => config('osm-pbf.assignment_radius_meters'),
                ],
                'fingerprint' => $fingerprint,
                'status' => 'running',
                'counters' => $this->counters(),
            ]);
        }
        $started = microtime(true);
        $counters = $run?->counters ?? $this->counters();
        $checkpoint = $run?->scope['checkpoint'] ?? 0;
        $diagnostics = ['skipped_reasons' => [], 'outside_nepal' => [], 'deduplicated_cross_representations' => [], 'stale_marked' => 0];
        $seenKeys = [];

        try {
            $run?->update(['status' => 'running', 'attempts' => $run->attempts + 1, 'started_at' => $run->started_at ?? now(), 'heartbeat_at' => now(), 'error' => null, 'finished_at' => null]);
            $grid = [];
            foreach ($localities as $element) {
                $url = 'https://www.openstreetmap.org/node/'.$element['id'];
                $destination = Destination::where('source_url', $url)->first();
                if (! $destination && ! $dryRun) {
                    $rawName = $element['tags']['name'] ?? $element['tags']['name:en'];
                    $destination = Destination::create([
                        'name' => mb_substr($rawName, 0, 150),
                        'canonical_name' => $this->nameNormalizer->canonicalName($rawName),
                        'slug' => 'osm-node-'.$element['id'].'-'.strtolower($manifest['region']),
                        'destination_type' => $element['tags']['place'],
                        'country_code' => $manifest['region'],
                        'latitude' => $element['lat'],
                        'longitude' => $element['lon'],
                        'osm_type' => 'node',
                        'osm_id' => $element['id'],
                        'data_source' => 'osm',
                        'source_license' => 'ODbL-1.0',
                        'import_batch_id' => $run?->id,
                        'first_seen_at' => now(),
                        'last_seen_at' => now(),
                        'verification_source' => 'OpenStreetMap PBF (unverified)',
                        'source_url' => $url,
                        'is_active' => true,
                        'status' => 'active',
                        'readiness_status' => 'imported',
                    ]);
                } elseif ($destination && ! $dryRun) {
                    $destination->forceFill(['last_seen_at' => now()])->saveQuietly();
                }
                if ($destination && ! $destination->is_active) {
                    continue;
                }
                // Existing destination display/coordinate edits remain authoritative.
                $lat = $destination ? $destination->latitude : $element['lat'];
                $lng = $destination ? $destination->longitude : $element['lon'];
                if ($lat === null || $lng === null) {
                    continue;
                }
                $grid[$this->cell((float) $lat, (float) $lng)][] = ['id' => $destination?->id ?? -$element['id'], 'lat' => (float) $lat, 'lng' => (float) $lng, 'osm_id' => $element['id']];
            }
            $batch = [];
            $line = 0;
            foreach ($this->records($manifest['path']) as $number => $record) {
                $line = $number;
                if ($number <= $checkpoint || $record['kind'] !== 'poi') {
                    continue;
                }
                $counters['total']++;
                $place = $this->normalizer->normalize($record['element']);
                $destinationId = $place ? $this->nearest($grid, $place['latitude'], $place['longitude']) : null;
                if ($place === null || $destinationId === null) {
                    $counters['skipped']++;
                    if (count($diagnostics['skipped_reasons']) < 50) {
                        $diagnostics['skipped_reasons'][] = [
                            'line' => $number,
                            'reason' => $place === null ? 'unmapped_or_invalid_element' : 'no_active_locality_within_radius',
                        ];
                    }
                } else {
                    $key = $place['osm_type'].':'.$place['osm_id'];
                    $seenKeys[] = $key;
                    if (! $this->boundary->isWithinNepal((float) $place['latitude'], (float) $place['longitude'])) {
                        if (count($diagnostics['outside_nepal']) < 50) {
                            $diagnostics['outside_nepal'][] = ['osm' => $key, 'name' => $place['name']];
                        }
                    }
                    if (isset($batch[$destinationId][$key])) {
                        $counters['skipped']++;
                    } else {
                        $batch[$destinationId][$key] = $place;
                    }
                }
                if ($counters['total'] % 200 === 0) {
                    $this->flush($run, $batch, $counters, $number, $dryRun, $diagnostics);
                    $batch = [];
                }
            }
            $this->flush($run, $batch, $counters, $line, $dryRun, $diagnostics);
            if ($markStale && $run && ! $dryRun && $seenKeys !== []) {
                $diagnostics['stale_marked'] = $this->imports->markMissingRecordsStale($run, $seenKeys, null, false);
            }
            $omissions = ($footer['counts']['invalid_geometry'] ?? 0) + ($footer['counts']['unsupported_relation'] ?? 0);
            $durationMs = (int) round((microtime(true) - $started) * 1000);
            $run?->update([
                'status' => $counters['skipped'] > 0 || $omissions > 0 ? 'partial' : 'succeeded',
                'counters' => $counters,
                'duration_ms' => $durationMs,
                'error_report' => $diagnostics,
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ]);

            return [
                'run_id' => $run?->id,
                'status' => $run?->status ?? 'dry-run',
                'duration_ms' => $durationMs,
                'localities' => count($localities),
                'counters' => $counters,
                'extract_counts' => $footer['counts'],
                'error_report' => $diagnostics,
            ];
        } catch (Throwable $exception) {
            $run?->refresh();
            $durationMs = (int) round((microtime(true) - $started) * 1000);
            $run?->update([
                'status' => ($run->scope['checkpoint'] ?? 0) > 0 ? 'partial' : 'failed',
                'duration_ms' => $durationMs,
                'error_report' => $diagnostics,
                'error' => mb_substr($exception->getMessage(), 0, 500),
                'heartbeat_at' => now(),
                'finished_at' => now(),
            ]);
            throw $exception;
        }
    }

    private function flush(?OsmImportRun $run, array $batch, array &$counters, int $line, bool $dryRun, array &$diagnostics = []): void
    {
        if ($dryRun) {
            foreach ($batch as $places) {
                $counters['eligible'] = ($counters['eligible'] ?? 0) + count($places);
            }

            return;
        }
        $lock = Cache::lock('geographic:import:execution', 80);
        if (! $lock->get()) {
            throw new GeographicException('Another geographic batch is running. Resume this PBF run later.', 409);
        }
        try {
            DB::transaction(function () use ($run, $batch, &$counters, $line, &$diagnostics): void {
                foreach ($batch as $destination => $places) {
                    $this->imports->persistBatch($run, array_values($places), $counters, (int) $destination, $diagnostics);
                }
                $scope = $run->scope;
                $scope['checkpoint'] = $line;
                $run->update(['scope' => $scope, 'counters' => $counters, 'heartbeat_at' => now()]);
            });
            Cache::forever('geographic.catalog_revision', (string) Str::uuid());
        } finally {
            $lock->release();
        }
    }

    private function nearest(array $grid, float $lat, float $lng): ?int
    {
        $radius = (float) config('osm-pbf.assignment_radius_meters');
        $best = null;
        $distance = $radius + 1;
        $tie = PHP_INT_MAX;
        // NP bounds only: at these latitudes 0.5 degrees exceeds the 25 km assignment cap.
        for ($y = (int) floor($lat * 2) - 1; $y <= (int) floor($lat * 2) + 1; $y++) {
            for ($x = (int) floor($lng * 2) - 1; $x <= (int) floor($lng * 2) + 1; $x++) {
                foreach ($grid[$y.':'.$x] ?? [] as $candidate) {
                    $meters = Haversine::meters($lat, $lng, $candidate['lat'], $candidate['lng']);
                    if ($meters <= $radius && ($meters < $distance || ($meters === $distance && $candidate['osm_id'] < $tie))) {
                        $distance = $meters;
                        $best = $candidate['id'];
                        $tie = $candidate['osm_id'];
                    }
                }
            }
        }

        return $best;
    }

    private function cell(float $lat, float $lng): string
    {
        return (int) floor($lat * 2).':'.(int) floor($lng * 2);
    }

    private function counters(): array
    {
        return ['total' => 0, 'created' => 0, 'updated' => 0, 'protected' => 0, 'skipped' => 0, 'failed' => 0];
    }

    private function records(string $path): Generator
    {
        $handle = fopen($path, 'rb');
        if (! $handle) {
            throw new GeographicException('Cannot read normalized PBF stream.');
        }
        $line = 0;
        $ended = false;
        try {
            while (($raw = fgets($handle, 1024 * 1024 + 1)) !== false) {
                $line++;
                if (! str_ends_with($raw, "\n") || $ended) {
                    throw new GeographicException('Truncated, oversized or trailing source record.', 422);
                }
                $record = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
                $kind = $record['kind'] ?? null;
                if (($line === 1 && ($kind !== 'header' || ($record['format'] ?? null) !== 1)) || ! in_array($kind, ['header', 'locality', 'poi', 'footer'], true) || ($line > 1 && $kind === 'header')) {
                    throw new GeographicException('Invalid normalized PBF stream format.', 422);
                }
                $ended = $kind === 'footer';
                yield $line => $record;
            }
            if (! $ended) {
                throw new GeographicException('The PBF extraction did not finish.', 422);
            }
        } finally {
            fclose($handle);
        }
    }
}
