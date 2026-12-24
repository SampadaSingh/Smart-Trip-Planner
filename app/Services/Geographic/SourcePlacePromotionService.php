<?php

namespace App\Services\Geographic;

use App\Models\Attraction;
use App\Models\Place;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SourcePlacePromotionService
{
    /** Map place category => attraction category. Places to eat and stay are not attractions. */
    public const SELECTABLE = ['religious' => 'temple', 'viewpoints' => 'viewpoint', 'museums' => 'museum', 'historic' => 'heritage',
        'attractions' => 'heritage', 'parks' => 'park', 'nature' => 'park'];

    /** Marks attractions a traveller added from the map, which nobody has reviewed yet. */
    public const TRAVELLER_SOURCE = 'traveller_selection';

    /** $admin is null when a traveller picks the place, so no admin review is logged. */
    public function promote(Place $source, array $assignment, ?User $admin, array $overrides = []): Attraction
    {
        return DB::transaction(function () use ($source, $assignment, $admin, $overrides) {
            // Serialize repeated submissions for this source. The attraction's existing
            // composite unique OSM identity also protects against concurrent importers.
            $source = Place::whereKey($source->id)->lockForUpdate()->firstOrFail();
            $existing = $source->attraction();
            if ($existing) {
                return $existing;
            }
            $values = [
                'destination_id' => $assignment['destination_id'],
                'category_id' => $assignment['category_id'],
                'name' => $assignment['name'],
                'slug' => mb_substr(Str::slug($assignment['name']) ?: 'place', 0, 150).'-'.$source->osm_type.'-'.$source->osm_id,
                'place_type' => 'attraction',
                'latitude' => $source->latitude, 'longitude' => $source->longitude,
                'coordinate_source' => $source->coordinate_source,
                'description' => $source->description, 'address' => $source->address,
                'subcategory' => $source->subcategory, 'opening_hours' => $source->opening_hours,
                'website' => $source->website && mb_strlen($source->website) <= 1000 && in_array(strtolower(parse_url($source->website, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true) ? $source->website : null,
                'phone' => $source->phone,
                'source_provider' => 'osm', 'data_source' => 'osm',
                'source_url' => 'https://www.openstreetmap.org/'.$source->osm_type.'/'.$source->osm_id,
                'source_name' => 'OpenStreetMap', 'osm_tags' => $source->osm_tags,
                'last_synced_at' => $source->last_synced_at,
                // Suitability review does not verify entrances, schedules or costs.
                'verification_status' => 'needs_review', 'is_active' => true,
                'curated_fields' => ['name', 'destination_id', 'category_id', 'latitude', 'longitude', 'coordinate_source'],
                'osm_snapshot' => [
                    'source_place_id' => $source->id, 'name' => $source->name,
                    'names' => $source->names, 'osm_version' => $source->osm_version,
                    'osm_updated_at' => $source->osm_updated_at?->toIso8601String(),
                    'imported_at' => $source->imported_at?->toIso8601String(),
                    'coordinate_source' => $source->coordinate_source,
                ],
            ];
            // createOrFirst recovers a unique-identity race without updating its winner.
            $attraction = Attraction::query()->createOrFirst(['osm_type' => $source->osm_type, 'osm_id' => $source->osm_id], array_merge($values, $overrides));
            if ($admin && $attraction->wasRecentlyCreated) {
                DB::table('admin_activity_logs')->insert([
                    'admin_user_id' => $admin->id, 'action' => 'geographic.source.promoted',
                    'entity_type' => Attraction::class, 'entity_id' => $attraction->id,
                    'description' => 'Reviewed source place #'.$source->id.' ('.$source->osm_type.'/'.$source->osm_id.').',
                    'created_at' => now(),
                ]);
            }

            return $attraction;
        }, 3);
    }
}
