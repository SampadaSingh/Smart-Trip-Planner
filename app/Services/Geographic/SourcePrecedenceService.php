<?php

namespace App\Services\Geographic;

use App\Models\AdminActivityLog;
use App\Models\Attraction;
use App\Models\Destination;
use App\Models\PlaceFieldProvenance;
use App\Models\PlaceReviewTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class SourcePrecedenceService
{
    public const PROVIDERS = [
        'human_review',
        'official_authority',
        'ntb',
        'osm',
        'wikidata',
        'geonames',
    ];

    public const DEFAULT_LICENSES = [
        'human_review' => 'Internal-Curated',
        'official_authority' => 'Official-Authority',
        'ntb' => 'NTB-Tourism-Public',
        'osm' => 'ODbL-1.0',
        'wikidata' => 'CC0-1.0',
        'geonames' => 'CC-BY-4.0',
    ];

    /**
     * Higher integer = higher precedence for the given field.
     *
     * @var array<string, array<string, int>>
     */
    private const FIELD_PRECEDENCE = [
        // Official government or destination authority leads visitor-facing operations
        'opening_hours' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 80, 'osm' => 60, 'wikidata' => 40, 'geonames' => 20],
        'entrance_fee' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 80, 'osm' => 55, 'wikidata' => 40, 'geonames' => 20],
        'nepali_entrance_fee' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 80, 'osm' => 55, 'wikidata' => 40, 'geonames' => 20],
        'fee_currency' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 80, 'osm' => 55, 'wikidata' => 40, 'geonames' => 20],
        'fee_basis' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 80, 'osm' => 55, 'wikidata' => 40, 'geonames' => 20],
        'phone' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 80, 'osm' => 65, 'wikidata' => 45, 'geonames' => 20],
        'email' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 80, 'osm' => 65, 'wikidata' => 45, 'geonames' => 20],
        'website' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 80, 'osm' => 65, 'wikidata' => 60, 'geonames' => 20],
        'official_website' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 85, 'osm' => 65, 'wikidata' => 60, 'geonames' => 20],
        'visitor_notes' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 85, 'osm' => 55, 'wikidata' => 40, 'geonames' => 20],
        'seasonal_notes' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 85, 'osm' => 50, 'wikidata' => 40, 'geonames' => 20],
        'accessibility_notes' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 80, 'osm' => 65, 'wikidata' => 40, 'geonames' => 20],
        'description' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 85, 'osm' => 55, 'wikidata' => 60, 'geonames' => 30],

        // Nepal Tourism Board & local offices lead destination classification & tourism copy
        'destination_type' => ['human_review' => 100, 'ntb' => 90, 'official_authority' => 85, 'osm' => 70, 'geonames' => 65, 'wikidata' => 55],
        'authority_reference' => ['human_review' => 100, 'ntb' => 90, 'official_authority' => 88, 'osm' => 40, 'wikidata' => 40, 'geonames' => 30],
        'best_season_notes' => ['human_review' => 100, 'ntb' => 90, 'official_authority' => 85, 'osm' => 40, 'wikidata' => 40, 'geonames' => 20],

        // OSM leads spatial geometry, coordinates, place types, access tags
        'latitude' => ['human_review' => 100, 'official_authority' => 85, 'osm' => 80, 'ntb' => 70, 'wikidata' => 60, 'geonames' => 55],
        'longitude' => ['human_review' => 100, 'official_authority' => 85, 'osm' => 80, 'ntb' => 70, 'wikidata' => 60, 'geonames' => 55],
        'geometry_type' => ['human_review' => 100, 'osm' => 90, 'official_authority' => 80, 'ntb' => 60, 'wikidata' => 50, 'geonames' => 30],
        'geometry_json' => ['human_review' => 100, 'osm' => 90, 'official_authority' => 80, 'ntb' => 60, 'wikidata' => 50, 'geonames' => 30],
        'place_type' => ['human_review' => 100, 'osm' => 85, 'official_authority' => 80, 'ntb' => 75, 'wikidata' => 55, 'geonames' => 45],
        'subcategory' => ['human_review' => 100, 'osm' => 85, 'official_authority' => 80, 'ntb' => 75, 'wikidata' => 55, 'geonames' => 45],
        'address' => ['human_review' => 100, 'official_authority' => 85, 'osm' => 80, 'ntb' => 70, 'wikidata' => 45, 'geonames' => 40],
        'name' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 82, 'osm' => 78, 'wikidata' => 72, 'geonames' => 65],

        // Wikidata leads cultural/knowledge identifiers
        'wikidata_id' => ['human_review' => 100, 'wikidata' => 90, 'official_authority' => 80, 'ntb' => 70, 'osm' => 68, 'geonames' => 55],
        'wikipedia' => ['human_review' => 100, 'wikidata' => 90, 'official_authority' => 75, 'ntb' => 65, 'osm' => 65, 'geonames' => 50],
        'commons_image_url' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 80, 'wikidata' => 70, 'osm' => 60, 'geonames' => 30],
        'local_name' => ['human_review' => 100, 'official_authority' => 90, 'ntb' => 80, 'osm' => 70, 'wikidata' => 60, 'geonames' => 40],

        // GeoNames leads gazetteer validation
        'geonames_id' => ['human_review' => 100, 'geonames' => 90, 'official_authority' => 80, 'ntb' => 70, 'wikidata' => 65, 'osm' => 50],
        'province' => ['human_review' => 100, 'official_authority' => 90, 'geonames' => 80, 'ntb' => 78, 'osm' => 72, 'wikidata' => 60],
        'district' => ['human_review' => 100, 'official_authority' => 90, 'geonames' => 80, 'ntb' => 78, 'osm' => 72, 'wikidata' => 60],
    ];

    private const DEFAULT_PRECEDENCE = [
        'human_review' => 100,
        'official_authority' => 90,
        'ntb' => 80,
        'osm' => 70,
        'wikidata' => 60,
        'geonames' => 50,
    ];

    public function rank(string $field, string $provider): int
    {
        return self::FIELD_PRECEDENCE[$field][$provider]
            ?? self::DEFAULT_PRECEDENCE[$provider]
            ?? 10;
    }

    public function entityType(Model $entity): string
    {
        return match (true) {
            $entity instanceof Destination => 'destination',
            $entity instanceof Attraction => 'attraction',
            default => throw new \InvalidArgumentException('Unsupported entity for provenance.'),
        };
    }

    /**
     * Apply a field update respecting source precedence and human-review protection.
     *
     * @param  array{
     *   provider: string,
     *   source_url?: ?string,
     *   source_identifier?: ?string,
     *   retrieved_at?: mixed,
     *   source_license?: ?string,
     *   data_version?: ?string,
     *   import_batch_id?: ?int,
     *   confidence_score?: ?float,
     *   review_status?: ?string
     * }  $meta
     * @return array{applied: bool, reason: string, review_task_id: ?int}
     */
    public function applyFieldUpdate(Model $entity, string $field, mixed $incomingValue, array $meta, ?User $actor = null): array
    {
        $entityType = $this->entityType($entity);
        $provider = $meta['provider'] ?? 'osm';
        $incomingRank = $this->rank($field, $provider);
        $incomingConfidence = (float) ($meta['confidence_score'] ?? $incomingRank);
        $license = $meta['source_license'] ?? (self::DEFAULT_LICENSES[$provider] ?? null);
        $retrievedAt = $meta['retrieved_at'] ?? now();
        $serializedIncoming = $this->serializeValue($incomingValue);

        return DB::transaction(function () use (
            $entity,
            $entityType,
            $field,
            $incomingValue,
            $serializedIncoming,
            $meta,
            $provider,
            $incomingRank,
            $incomingConfidence,
            $license,
            $retrievedAt,
            $actor
        ): array {
            $currentValue = $entity->getAttribute($field);
            $serializedCurrent = $this->serializeValue($currentValue);

            $activeProvenance = PlaceFieldProvenance::where('entity_type', $entityType)
                ->where('entity_id', $entity->getKey())
                ->where('field_name', $field)
                ->where('is_active', true)
                ->first();

            $curatedFields = $entity instanceof Attraction ? ($entity->curated_fields ?? []) : [];
            $isHumanProtected = $provider !== 'human_review' && (
                in_array($field, $curatedFields, true)
                || ($activeProvenance !== null && ($activeProvenance->provider === 'human_review' || $activeProvenance->review_status === 'approved'))
                || ($entity instanceof Destination && $entity->verified_at !== null && $currentValue !== null && $currentValue !== '')
                || ($entity instanceof Attraction && $entity->verification_status === 'verified' && $currentValue !== null && $currentValue !== '')
            );

            $lowerPrecedenceOrConfidence = $activeProvenance !== null
                && $currentValue !== null
                && $currentValue !== ''
                && (
                    $incomingRank < (int) $activeProvenance->precedence_rank
                    || ($incomingRank === (int) $activeProvenance->precedence_rank && $incomingConfidence < (float) $activeProvenance->confidence_score)
                );
            // Older authority records may predate per-field provenance.
            $lowerPrecedenceOrConfidence = $lowerPrecedenceOrConfidence
                || ($provider === 'wikidata' && $entity instanceof Attraction
                    && $entity->source_provider === 'official_authority'
                    && $currentValue !== null && $currentValue !== '');

            $valuesDiffer = $serializedIncoming !== null && (
                is_numeric($serializedCurrent) && is_numeric($serializedIncoming)
                    ? abs((float) $serializedCurrent - (float) $serializedIncoming) >= 1e-6
                    : $serializedCurrent !== $serializedIncoming
            );

            if (($isHumanProtected || $lowerPrecedenceOrConfidence) && ! $valuesDiffer) {
                return ['applied' => true, 'reason' => 'unchanged_protected', 'review_task_id' => null];
            }

            if (($isHumanProtected || $lowerPrecedenceOrConfidence) && $valuesDiffer) {
                PlaceFieldProvenance::updateOrCreate(
                    [
                        'entity_type' => $entityType,
                        'entity_id' => $entity->getKey(),
                        'field_name' => $field,
                        'provider' => $provider,
                    ],
                    [
                        'source_url' => $meta['source_url'] ?? null,
                        'source_identifier' => $meta['source_identifier'] ?? null,
                        'retrieved_at' => $retrievedAt,
                        'source_license' => $license,
                        'data_version' => $meta['data_version'] ?? null,
                        'import_batch_id' => $meta['import_batch_id'] ?? null,
                        'confidence_score' => $incomingConfidence,
                        'precedence_rank' => $incomingRank,
                        'review_status' => 'pending_review',
                        'field_value_snapshot' => $serializedIncoming,
                        'is_active' => false,
                    ]
                );

                $existingTask = PlaceReviewTask::where('entity_type', $entityType)
                    ->where('entity_id', $entity->getKey())
                    ->where('task_type', 'field_conflict')
                    ->where('field_name', $field)
                    ->where('status', 'pending')
                    ->first();

                if ($existingTask) {
                    $existingTask->update([
                        'proposed_value' => $serializedIncoming,
                        'proposed_provider' => $provider,
                        'proposed_source_url' => $meta['source_url'] ?? null,
                        'proposed_source_license' => $license,
                        'proposed_confidence' => $incomingConfidence,
                        'import_batch_id' => $meta['import_batch_id'] ?? null,
                    ]);
                    $task = $existingTask;
                } else {
                    $task = PlaceReviewTask::create([
                        'entity_type' => $entityType,
                        'entity_id' => $entity->getKey(),
                        'task_type' => 'field_conflict',
                        'field_name' => $field,
                        'current_value' => $serializedCurrent,
                        'proposed_value' => $serializedIncoming,
                        'proposed_provider' => $provider,
                        'proposed_source_url' => $meta['source_url'] ?? null,
                        'proposed_source_license' => $license,
                        'proposed_confidence' => $incomingConfidence,
                        'import_batch_id' => $meta['import_batch_id'] ?? null,
                        'reason' => $isHumanProtected
                            ? "Incoming {$provider} value differs from human-reviewed {$field}; previous value preserved."
                            : "Incoming {$provider} value has lower precedence/confidence than active {$activeProvenance->provider} value.",
                        'status' => 'pending',
                        'created_by_user_id' => $actor?->id,
                    ]);
                }

                return [
                    'applied' => false,
                    'reason' => $isHumanProtected ? 'preserved_human_reviewed' : 'lower_precedence_review_queued',
                    'review_task_id' => $task->id,
                ];
            }

            if ($activeProvenance && $activeProvenance->provider !== $provider) {
                $activeProvenance->update(['is_active' => false, 'review_status' => $activeProvenance->review_status === 'approved' ? 'approved' : 'superseded']);
            }

            $reviewStatus = $meta['review_status'] ?? ($provider === 'human_review' ? 'approved' : 'unreviewed');

            PlaceFieldProvenance::updateOrCreate(
                [
                    'entity_type' => $entityType,
                    'entity_id' => $entity->getKey(),
                    'field_name' => $field,
                    'provider' => $provider,
                ],
                [
                    'source_url' => $meta['source_url'] ?? null,
                    'source_identifier' => $meta['source_identifier'] ?? null,
                    'retrieved_at' => $retrievedAt,
                    'source_license' => $license,
                    'data_version' => $meta['data_version'] ?? null,
                    'import_batch_id' => $meta['import_batch_id'] ?? null,
                    'confidence_score' => $incomingConfidence,
                    'precedence_rank' => $incomingRank,
                    'review_status' => $reviewStatus,
                    'reviewed_by_user_id' => $provider === 'human_review' ? $actor?->id : null,
                    'reviewed_at' => $provider === 'human_review' ? now() : null,
                    'field_value_snapshot' => $serializedIncoming,
                    'is_active' => true,
                ]
            );

            $entity->setAttribute($field, $incomingValue);
            if ($provider === 'human_review' && $entity instanceof Attraction) {
                $entity->curated_fields = array_values(array_unique(array_merge($entity->curated_fields ?? [], [$field])));
            }
            $entity->save();

            return [
                'applied' => true,
                'reason' => 'updated',
                'review_task_id' => null,
            ];
        });
    }

    public function recordCuratedProvenance(Model $entity, array $fields, User $admin, ?string $sourceNotes = null): void
    {
        $entityType = $this->entityType($entity);
        foreach (array_values(array_unique($fields)) as $field) {
            if (! in_array($field, array_merge($entity->getFillable(), ['tags', 'weekly_hours', 'date_exceptions']), true)) {
                continue;
            }
            $value = $entity->getAttribute($field);
            PlaceFieldProvenance::where('entity_type', $entityType)
                ->where('entity_id', $entity->getKey())
                ->where('field_name', $field)
                ->where('provider', '!=', 'human_review')
                ->where('is_active', true)
                ->update(['is_active' => false]);

            PlaceFieldProvenance::updateOrCreate(
                [
                    'entity_type' => $entityType,
                    'entity_id' => $entity->getKey(),
                    'field_name' => $field,
                    'provider' => 'human_review',
                ],
                [
                    'source_url' => null,
                    'source_identifier' => 'admin:'.$admin->id,
                    'retrieved_at' => now(),
                    'source_license' => self::DEFAULT_LICENSES['human_review'],
                    'data_version' => 'curated',
                    'confidence_score' => 100.00,
                    'precedence_rank' => $this->rank($field, 'human_review'),
                    'review_status' => 'approved',
                    'reviewed_by_user_id' => $admin->id,
                    'reviewed_at' => now(),
                    'field_value_snapshot' => $this->serializeValue($value) ?? $sourceNotes,
                    'is_active' => true,
                ]
            );
        }
    }

    public function resolveReviewTask(PlaceReviewTask $task, string $decision, User $admin, ?string $notes = null): void
    {
        DB::transaction(function () use ($task, $decision, $admin, $notes): void {
            $task = PlaceReviewTask::whereKey($task->id)->lockForUpdate()->firstOrFail();
            if ($task->status !== 'pending') {
                return;
            }

            $entity = $task->entity_type === 'destination'
                ? Destination::findOrFail($task->entity_id)
                : Attraction::findOrFail($task->entity_id);

            $oldValues = [];
            $newValues = [];

            if ($decision === 'approved' && $task->task_type === 'field_conflict' && filled($task->field_name)) {
                $field = $task->field_name;
                $oldValues[$field] = $entity->getAttribute($field);
                $decoded = $this->deserializeValue($task->proposed_value);
                $entity->setAttribute($field, $decoded);
                if ($entity instanceof Attraction) {
                    $entity->curated_fields = array_values(array_unique(array_merge($entity->curated_fields ?? [], [$field])));
                }
                $entity->save();
                $newValues[$field] = $decoded;

                PlaceFieldProvenance::where('entity_type', $task->entity_type)
                    ->where('entity_id', $task->entity_id)
                    ->where('field_name', $field)
                    ->update(['is_active' => false]);

                PlaceFieldProvenance::where('entity_type', $task->entity_type)
                    ->where('entity_id', $task->entity_id)
                    ->where('field_name', $field)
                    ->where('provider', $task->proposed_provider ?? 'osm')
                    ->update([
                        'is_active' => true,
                        'review_status' => 'approved',
                        'reviewed_by_user_id' => $admin->id,
                        'reviewed_at' => now(),
                    ]);
            } elseif ($decision === 'approved' && $task->task_type === 'stale_record') {
                $oldValues['is_stale'] = $entity->is_stale ?? false;
                $oldValues['readiness_status'] = $entity->readiness_status;
                if ($entity instanceof Attraction) {
                    $entity->is_stale = false;
                    $entity->stale_detected_at = null;
                    $entity->stale_reason = null;
                    $entity->readiness_status = $entity->verification_status === 'verified' ? 'verified' : 'needs_review';
                    $entity->last_human_reviewed_at = now();
                    $entity->reviewed_by_user_id = $admin->id;
                    $entity->save();
                } elseif ($entity instanceof Destination) {
                    $entity->stale_detected_at = null;
                    $entity->stale_reason = null;
                    $entity->readiness_status = $entity->verified_at !== null ? 'verified' : 'needs_review';
                    $entity->last_human_reviewed_at = now();
                    $entity->reviewed_by_user_id = $admin->id;
                    $entity->save();
                }
                $newValues['readiness_status'] = $entity->readiness_status;
            } elseif ($decision === 'rejected' && $task->task_type === 'field_conflict' && filled($task->field_name)) {
                PlaceFieldProvenance::where('entity_type', $task->entity_type)
                    ->where('entity_id', $task->entity_id)
                    ->where('field_name', $task->field_name)
                    ->where('provider', $task->proposed_provider ?? 'osm')
                    ->update([
                        'review_status' => 'rejected',
                        'reviewed_by_user_id' => $admin->id,
                        'reviewed_at' => now(),
                    ]);
            }

            $task->update([
                'status' => $decision,
                'resolved_by_user_id' => $admin->id,
                'resolved_at' => now(),
                'resolution_notes' => $notes,
            ]);

            AdminActivityLog::create([
                'admin_user_id' => $admin->id,
                'action' => "geographic.review_task.{$decision}",
                'entity_type' => $entity::class,
                'entity_id' => $entity->getKey(),
                'description' => "Review task #{$task->id} ({$task->task_type}) marked {$decision}.",
                'old_values' => $oldValues ?: null,
                'new_values' => $newValues ?: null,
                'metadata' => ['task_id' => $task->id, 'field' => $task->field_name, 'notes' => $notes],
                'created_at' => now(),
            ]);
        });
    }

    private function serializeValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        return (string) $value;
    }

    private function deserializeValue(?string $raw): mixed
    {
        if ($raw === null) {
            return null;
        }
        if (str_starts_with($raw, '{') || str_starts_with($raw, '[')) {
            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        return $raw;
    }
}
