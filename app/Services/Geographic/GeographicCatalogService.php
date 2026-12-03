<?php

namespace App\Services\Geographic;

use App\Models\Attraction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class GeographicCatalogService
{
    public function query(array $filters): Builder
    {
        return Attraction::query()->with(['category', 'destination'])
            ->where('is_active', true)->whereHas('destination', fn (Builder $query) => $query->where('is_active', true))
            ->when($filters['q'] ?? null, fn (Builder $query, string $term) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->when($filters['category_id'] ?? null, fn (Builder $query, $id) => $query->where('category_id', $id))
            ->when($filters['destination_id'] ?? null, fn (Builder $query, $id) => $query->where('destination_id', $id));
    }

    public function bounds(array $filters): array
    {
        $key = 'geographic.bounds.'.Cache::get('geographic.catalog_revision', 'initial').'.'.hash('sha256', json_encode($filters));

        return Cache::remember($key, 60, function () use ($filters) {
            $places = $this->query($filters)->whereBetween('latitude', [$filters['south'], $filters['north']])
                ->where(function (Builder $query) use ($filters) {
                    if ($filters['west'] > $filters['east']) {
                        $query->where('longitude', '>=', $filters['west'])->orWhere('longitude', '<=', $filters['east']);
                    } else {
                        $query->whereBetween('longitude', [$filters['west'], $filters['east']]);
                    }
                })->orderBy('id')->limit(config('geographic.marker_limit', 250) + 1)->get();

            return ['data' => $places->take(config('geographic.marker_limit', 250))->map(fn (Attraction $place) => $this->serialize($place))->values()->all(), 'truncated' => $places->count() > config('geographic.marker_limit', 250)];
        });
    }

    public function serialize(Attraction $place): array
    {
        return [
            'record_type' => 'attraction', 'selection_key' => 'attraction:'.$place->id,
            'id' => $place->id, 'name' => $place->name,
            'latitude' => $place->latitude === null ? null : (float) $place->latitude,
            'longitude' => $place->longitude === null ? null : (float) $place->longitude,
            'category' => $place->category?->name, 'category_slug' => $place->category?->slug,
            'destination' => $place->destination?->name, 'subcategory' => $place->subcategory,
            'address' => $place->address, 'opening_hours' => $place->opening_hours,
            'description' => $place->description, 'image_url' => $place->image_path ? asset($place->image_path) : null,
            'estimated_visit_minutes' => $place->estimated_visit_minutes,
            'coordinate_source' => $place->coordinate_source,
            'source_provider' => $place->source_provider, 'verification_status' => $place->verification_status,
            'last_synced_at' => $place->last_synced_at?->toIso8601String(),
            'url' => route('geographic.places.show', $place),
            'distance_meters' => isset($place->distance_meters) ? (float) $place->distance_meters : null,
        ];
    }

    public function invalidate(): void
    {
        Cache::forever('geographic.catalog_revision', (string) Str::uuid());
    }
}
