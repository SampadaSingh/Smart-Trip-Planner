<?php

namespace App\Services\Geographic;

use App\Models\AdminActivityLog;
use App\Models\Attraction;
use App\Models\Destination;
use App\Models\PlaceAlias;
use App\Models\PlaceDuplicateCandidate;
use App\Models\PlaceFieldProvenance;
use App\Models\PlaceMedia;
use App\Models\PlaceReviewTask;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class PlaceMergeSplitService
{
    public function __construct(
        private PlaceNameNormalizer $normalizer,
        private DataQualityScoreService $scores,
        private GeographicCatalogService $catalog,
    ) {}

    public function mergeAttractions(
        Attraction $primary,
        Attraction $duplicate,
        array $fieldChoices,
        User $admin,
        ?string $notes = null
    ): Attraction {
        if ($primary->id === $duplicate->id) {
            throw new InvalidArgumentException('Cannot merge an attraction into itself.');
        }

        $merged = DB::transaction(function () use ($primary, $duplicate, $fieldChoices, $admin, $notes): Attraction {
            $ids = [$primary->id, $duplicate->id];
            sort($ids);
            $locked = Attraction::whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');
            $primary = $locked->get($primary->id) ?? throw new InvalidArgumentException('Primary attraction not found.');
            $duplicate = $locked->get($duplicate->id) ?? throw new InvalidArgumentException('Duplicate attraction not found.');

            $oldSnapshot = [
                'primary' => $primary->only(['name', 'destination_id', 'category_id', 'latitude', 'longitude', 'osm_type', 'osm_id', 'wikidata_id', 'geonames_id', 'description']),
                'duplicate' => $duplicate->only(['id', 'name', 'destination_id', 'category_id', 'latitude', 'longitude', 'osm_type', 'osm_id', 'wikidata_id', 'geonames_id', 'readiness_status']),
            ];

            $selectableFields = [
                'name', 'destination_id', 'category_id', 'latitude', 'longitude', 'coordinate_source',
                'description', 'short_description', 'visitor_notes', 'address', 'website', 'phone',
                'email', 'estimated_visit_minutes', 'entrance_fee', 'nepali_entrance_fee', 'fee_currency', 'fee_basis',
                'accessibility_notes', 'wikidata_id', 'wikipedia', 'geonames_id', 'official_source_id',
            ];

            foreach ($selectableFields as $field) {
                $choice = $fieldChoices[$field] ?? null;
                if ($choice === 'duplicate') {
                    $primary->setAttribute($field, $duplicate->getAttribute($field));
                } elseif ($choice === null && blank($primary->getAttribute($field)) && filled($duplicate->getAttribute($field))) {
                    $primary->setAttribute($field, $duplicate->getAttribute($field));
                }
            }

            // Preserve secondary name as a searchable alias
            if ($duplicate->name !== '' && strcasecmp($duplicate->name, $primary->name) !== 0) {
                PlaceAlias::firstOrCreate(
                    [
                        'entity_type' => 'attraction',
                        'entity_id' => $primary->id,
                        'normalized_alias' => $this->normalizer->normalizeForComparison($duplicate->name),
                        'alias_type' => 'alternate',
                    ],
                    [
                        'alias' => $duplicate->name,
                        'transliteration_key' => $this->normalizer->transliterationKey($duplicate->name),
                        'source_provider' => $duplicate->source_provider ?? 'human_review',
                        'is_reviewed' => true,
                    ]
                );
            }

            // Move aliases, media, provenances, review tasks cleanly
            foreach (PlaceAlias::where('entity_type', 'attraction')->where('entity_id', $duplicate->id)->get() as $alias) {
                PlaceAlias::firstOrCreate(
                    [
                        'entity_type' => 'attraction',
                        'entity_id' => $primary->id,
                        'normalized_alias' => $alias->normalized_alias,
                        'alias_type' => $alias->alias_type,
                    ],
                    [
                        'alias' => $alias->alias,
                        'transliteration_key' => $alias->transliteration_key,
                        'locale' => $alias->locale,
                        'source_provider' => $alias->source_provider,
                        'is_preferred' => false,
                        'is_reviewed' => $alias->is_reviewed,
                    ]
                );
            }

            PlaceMedia::where('attraction_id', $duplicate->id)->update(['attraction_id' => $primary->id, 'is_primary' => false]);

            foreach (PlaceFieldProvenance::where('entity_type', 'attraction')->where('entity_id', $duplicate->id)->get() as $prov) {
                $exists = PlaceFieldProvenance::where([
                    'entity_type' => 'attraction',
                    'entity_id' => $primary->id,
                    'field_name' => $prov->field_name,
                    'provider' => $prov->provider,
                ])->exists();
                if (! $exists) {
                    $prov->update(['entity_id' => $primary->id, 'is_active' => false]);
                }
            }

            PlaceReviewTask::where('entity_type', 'attraction')
                ->where('entity_id', $duplicate->id)
                ->where('status', 'pending')
                ->update(['entity_id' => $primary->id]);

            // Preserve child FK tables safely without duplicate pivot conflicts
            $this->reassignPivotTable('saved_places', 'user_id', $duplicate->id, $primary->id);
            $this->reassignPivotTable('trip_attraction_preferences', 'trip_id', $duplicate->id, $primary->id);
            $this->reassignPivotTable('attraction_tags', 'tag_id', $duplicate->id, $primary->id);
            DB::table('itinerary_stops')->where('attraction_id', $duplicate->id)->update(['attraction_id' => $primary->id]);
            DB::table('trekking_routes')->where('start_attraction_id', $duplicate->id)->update(['start_attraction_id' => $primary->id]);
            DB::table('trekking_routes')->where('end_attraction_id', $duplicate->id)->update(['end_attraction_id' => $primary->id]);
            DB::table('trekking_stages')->where('from_attraction_id', $duplicate->id)->update(['from_attraction_id' => $primary->id]);
            DB::table('trekking_stages')->where('to_attraction_id', $duplicate->id)->update(['to_attraction_id' => $primary->id]);
            DB::table('trekking_stages')->where('overnight_attraction_id', $duplicate->id)->update(['overnight_attraction_id' => $primary->id]);
            DB::table('graph_nodes')->where('attraction_id', $duplicate->id)->update(['attraction_id' => $primary->id]);
            DB::table('trips')->where('start_location_id', $duplicate->id)->update(['start_location_id' => $primary->id]);
            DB::table('trips')->where('end_location_id', $duplicate->id)->update(['end_location_id' => $primary->id]);

            // Record merged OSM representation in primary snapshot for traceability & split support
            $snapshot = $primary->osm_snapshot ?? [];
            $mergedHistory = $snapshot['merged_records'] ?? [];
            $mergedHistory[] = [
                'attraction_id' => $duplicate->id,
                'name' => $duplicate->name,
                'osm_type' => $duplicate->osm_type,
                'osm_id' => $duplicate->osm_id,
                'merged_at' => now()->toIso8601String(),
                'merged_by' => $admin->id,
            ];
            $snapshot['merged_records'] = $mergedHistory;
            $primary->osm_snapshot = $snapshot;
            $primary->last_human_reviewed_at = now();
            $primary->reviewed_by_user_id = $admin->id;
            $primary->save();

            // Archive duplicate safely instead of deleting (keeps merge lineage)
            $duplicate->forceFill([
                'is_active' => false,
                'readiness_status' => 'archived',
                'merged_into_attraction_id' => $primary->id,
                'reviewed_by_user_id' => $admin->id,
                'last_human_reviewed_at' => now(),
                'rejected_reason' => $notes ?: "Merged into attraction #{$primary->id} ({$primary->name}).",
            ])->save();

            PlaceDuplicateCandidate::where('status', 'pending')
                ->where(function ($q) use ($primary, $duplicate): void {
                    $q->where(fn ($a) => $a->where('left_type', 'attraction')->where('left_id', $primary->id)->where('right_type', 'attraction')->where('right_id', $duplicate->id))
                        ->orWhere(fn ($b) => $b->where('left_type', 'attraction')->where('left_id', $duplicate->id)->where('right_type', 'attraction')->where('right_id', $primary->id));
                })
                ->update([
                    'status' => 'merged',
                    'reviewed_by_user_id' => $admin->id,
                    'reviewed_at' => now(),
                    'resolution_notes' => $notes ?: "Merged #{$duplicate->id} into #{$primary->id}.",
                ]);

            $this->scores->refreshAttraction($primary);

            AdminActivityLog::create([
                'admin_user_id' => $admin->id,
                'action' => 'geographic.attraction.merged',
                'entity_type' => Attraction::class,
                'entity_id' => $primary->id,
                'description' => "Merged attraction #{$duplicate->id} ({$duplicate->name}) into #{$primary->id} ({$primary->name}).",
                'old_values' => $oldSnapshot,
                'new_values' => $primary->only(['id', 'name', 'destination_id', 'category_id', 'latitude', 'longitude', 'wikidata_id', 'geonames_id']),
                'metadata' => ['duplicate_id' => $duplicate->id, 'field_choices' => $fieldChoices, 'notes' => $notes],
                'created_at' => now(),
            ]);

            return $primary->fresh();
        }, 3);

        $this->catalog->invalidate();

        return $merged;
    }

    /**
     * Split a merged attraction (restoring an archived record) OR split a multi-entity attraction into two distinct attractions.
     *
     * @return array{primary: Attraction, split: Attraction}
     */
    public function splitAttraction(
        Attraction $source,
        array $newAttributes,
        User $admin,
        ?Attraction $restoreArchived = null,
        ?string $notes = null
    ): array {
        $result = DB::transaction(function () use ($source, $newAttributes, $admin, $restoreArchived, $notes): array {
            $source = Attraction::whereKey($source->id)->lockForUpdate()->firstOrFail();

            if ($restoreArchived !== null) {
                $restored = Attraction::whereKey($restoreArchived->id)->lockForUpdate()->firstOrFail();
                if ((int) $restored->merged_into_attraction_id !== (int) $source->id) {
                    throw new InvalidArgumentException("Attraction #{$restored->id} was not merged into #{$source->id}.");
                }
                $restored->forceFill([
                    'merged_into_attraction_id' => null,
                    'is_active' => true,
                    'readiness_status' => 'needs_review',
                    'verification_status' => 'needs_review',
                    'rejected_reason' => null,
                    'last_human_reviewed_at' => now(),
                    'reviewed_by_user_id' => $admin->id,
                ])->save();
                $split = $restored;
            } else {
                $name = $newAttributes['name'] ?? ($source->name.' (Split)');
                $baseSlug = $this->normalizer->slug($name);
                $destinationId = $newAttributes['destination_id'] ?? $source->destination_id;
                $slug = $baseSlug;
                for ($suffix = 2; Attraction::where('destination_id', $destinationId)->where('slug', $slug)->exists(); $suffix++) {
                    $slug = Str::limit($baseSlug, 180, '').'-'.$suffix;
                }

                $split = Attraction::create([
                    'destination_id' => $destinationId,
                    'category_id' => $newAttributes['category_id'] ?? $source->category_id,
                    'name' => $name,
                    'canonical_name' => $this->normalizer->canonicalName($name),
                    'slug' => $slug,
                    'place_type' => $newAttributes['place_type'] ?? $source->place_type,
                    'subcategory' => $newAttributes['subcategory'] ?? $source->subcategory,
                    'latitude' => $newAttributes['latitude'] ?? $source->latitude,
                    'longitude' => $newAttributes['longitude'] ?? $source->longitude,
                    'coordinate_source' => $newAttributes['coordinate_source'] ?? 'administrator',
                    'description' => $newAttributes['description'] ?? null,
                    'osm_type' => $newAttributes['osm_type'] ?? null,
                    'osm_id' => $newAttributes['osm_id'] ?? null,
                    'wikidata_id' => $newAttributes['wikidata_id'] ?? null,
                    'source_provider' => $source->source_provider ?? 'manual',
                    'data_source' => $source->data_source ?? 'manual',
                    'verification_status' => 'needs_review',
                    'readiness_status' => 'needs_review',
                    'is_active' => true,
                    'last_human_reviewed_at' => now(),
                    'reviewed_by_user_id' => $admin->id,
                ]);
            }

            PlaceDuplicateCandidate::where(function ($q) use ($source, $split): void {
                $q->where(fn ($a) => $a->where('left_type', 'attraction')->where('left_id', $source->id)->where('right_type', 'attraction')->where('right_id', $split->id))
                    ->orWhere(fn ($b) => $b->where('left_type', 'attraction')->where('left_id', $split->id)->where('right_type', 'attraction')->where('right_id', $source->id));
            })->update([
                'status' => 'split',
                'reviewed_by_user_id' => $admin->id,
                'reviewed_at' => now(),
                'resolution_notes' => $notes ?: "Split #{$split->id} from #{$source->id}.",
            ]);

            $this->scores->refreshAttraction($source);
            $this->scores->refreshAttraction($split);

            AdminActivityLog::create([
                'admin_user_id' => $admin->id,
                'action' => 'geographic.attraction.split',
                'entity_type' => Attraction::class,
                'entity_id' => $source->id,
                'description' => "Split attraction #{$split->id} ({$split->name}) from #{$source->id} ({$source->name}).",
                'old_values' => ['source_id' => $source->id, 'source_name' => $source->name],
                'new_values' => ['split_id' => $split->id, 'split_name' => $split->name],
                'metadata' => ['notes' => $notes, 'restored_archived' => $restoreArchived !== null],
                'created_at' => now(),
            ]);

            return ['primary' => $source->fresh(), 'split' => $split->fresh()];
        }, 3);

        $this->catalog->invalidate();

        return $result;
    }

    public function mergeDestinations(Destination $primary, Destination $duplicate, User $admin, ?string $notes = null): Destination
    {
        if ($primary->id === $duplicate->id) {
            throw new InvalidArgumentException('Cannot merge a destination into itself.');
        }

        $merged = DB::transaction(function () use ($primary, $duplicate, $admin, $notes): Destination {
            $ids = [$primary->id, $duplicate->id];
            sort($ids);
            $locked = Destination::whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');
            $primary = $locked->get($primary->id) ?? throw new InvalidArgumentException('Primary destination not found.');
            $duplicate = $locked->get($duplicate->id) ?? throw new InvalidArgumentException('Duplicate destination not found.');

            if ($duplicate->name !== '' && strcasecmp($duplicate->name, $primary->name) !== 0) {
                PlaceAlias::firstOrCreate(
                    [
                        'entity_type' => 'destination',
                        'entity_id' => $primary->id,
                        'normalized_alias' => $this->normalizer->normalizeForComparison($duplicate->name),
                        'alias_type' => 'alternate',
                    ],
                    [
                        'alias' => $duplicate->name,
                        'transliteration_key' => $this->normalizer->transliterationKey($duplicate->name),
                        'source_provider' => $duplicate->data_source ?? 'human_review',
                        'is_reviewed' => true,
                    ]
                );
            }

            DB::table('attractions')->where('destination_id', $duplicate->id)->update(['destination_id' => $primary->id]);
            DB::table('destinations')->where('parent_id', $duplicate->id)->update(['parent_id' => $primary->id]);
            DB::table('trips')->where('destination_id', $duplicate->id)->update(['destination_id' => $primary->id]);
            $this->reassignDestinationPivot('trip_destinations', $duplicate->id, $primary->id);
            DB::table('transport_rates')->where('destination_id', $duplicate->id)->update(['destination_id' => $primary->id]);
            DB::table('trekking_routes')->where('destination_id', $duplicate->id)->update(['destination_id' => $primary->id]);
            DB::table('graph_nodes')->where('destination_id', $duplicate->id)->update(['destination_id' => $primary->id]);
            DB::table('occasion_events')->where('destination_id', $duplicate->id)->update(['destination_id' => $primary->id]);

            $duplicate->forceFill([
                'is_active' => false,
                'status' => 'archived',
                'readiness_status' => 'archived',
                'rejection_reason' => $notes ?: "Merged into destination #{$primary->id} ({$primary->name}).",
                'reviewed_by_user_id' => $admin->id,
                'last_human_reviewed_at' => now(),
            ])->save();

            PlaceDuplicateCandidate::where('status', 'pending')
                ->where(function ($q) use ($primary, $duplicate): void {
                    $q->where(fn ($a) => $a->where('left_type', 'destination')->where('left_id', $primary->id)->where('right_type', 'destination')->where('right_id', $duplicate->id))
                        ->orWhere(fn ($b) => $b->where('left_type', 'destination')->where('left_id', $duplicate->id)->where('right_type', 'destination')->where('right_id', $primary->id));
                })
                ->update([
                    'status' => 'merged',
                    'reviewed_by_user_id' => $admin->id,
                    'reviewed_at' => now(),
                    'resolution_notes' => $notes ?: "Merged destination #{$duplicate->id} into #{$primary->id}.",
                ]);

            $this->scores->refreshDestination($primary);

            AdminActivityLog::create([
                'admin_user_id' => $admin->id,
                'action' => 'geographic.destination.merged',
                'entity_type' => Destination::class,
                'entity_id' => $primary->id,
                'description' => "Merged destination #{$duplicate->id} ({$duplicate->name}) into #{$primary->id} ({$primary->name}).",
                'old_values' => ['duplicate_id' => $duplicate->id, 'duplicate_name' => $duplicate->name],
                'new_values' => ['primary_id' => $primary->id, 'primary_name' => $primary->name],
                'metadata' => ['notes' => $notes],
                'created_at' => now(),
            ]);

            return $primary->fresh();
        }, 3);

        $this->catalog->invalidate();

        return $merged;
    }

    private function reassignPivotTable(string $table, string $otherKey, int $fromAttractionId, int $toAttractionId): void
    {
        $existingKeys = DB::table($table)->where('attraction_id', $toAttractionId)->pluck($otherKey)->all();
        if ($existingKeys !== []) {
            DB::table($table)->where('attraction_id', $fromAttractionId)->whereIn($otherKey, $existingKeys)->delete();
        }
        DB::table($table)->where('attraction_id', $fromAttractionId)->update(['attraction_id' => $toAttractionId]);
    }

    private function reassignDestinationPivot(string $table, int $fromDestinationId, int $toDestinationId): void
    {
        $existingTrips = DB::table($table)->where('destination_id', $toDestinationId)->pluck('trip_id')->all();
        if ($existingTrips !== []) {
            DB::table($table)->where('destination_id', $fromDestinationId)->whereIn('trip_id', $existingTrips)->delete();
        }
        DB::table($table)->where('destination_id', $fromDestinationId)->update(['destination_id' => $toDestinationId]);
    }
}
