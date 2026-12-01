<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use InvalidArgumentException;

class OsmTagNormalizer
{
    public function normalize(array $element, array $preferredCategories = []): ?array
    {
        $type = $element['type'] ?? null;
        $id = $element['id'] ?? null;
        if (! in_array($type, ['node', 'way', 'relation'], true) || ! is_int($id) || $id < 1) {
            return null;
        }
        $tags = $element['tags'] ?? [];
        if (! is_array($tags)) {
            return null;
        }
        $coordinates = $type === 'node' ? $element : ($element['center'] ?? []);
        if (! is_array($coordinates) || ! is_numeric($coordinates['lat'] ?? null) || ! is_numeric($coordinates['lon'] ?? null)) {
            return null;
        }
        try {
            Haversine::validate((float) $coordinates['lat'], (float) $coordinates['lon']);
        } catch (InvalidArgumentException) {
            return null;
        }
        $category = $this->category($tags, $preferredCategories);
        if ($category === null) {
            return null;
        }
        $name = $this->text($tags, 'name', 180) ?? $this->text($tags, 'name:en', 180);
        $address = $this->text($tags, 'addr:full', 1000);
        if ($address === null) {
            $parts = [];
            foreach (['addr:housenumber', 'addr:street', 'addr:suburb', 'addr:city', 'addr:district', 'addr:postcode', 'addr:country'] as $key) {
                if ($value = $this->text($tags, $key, 180)) {
                    $parts[] = $value;
                }
            }
            $address = $parts ? implode(', ', $parts) : null;
        }
        $subcategory = null;
        foreach (['tourism', 'historic', 'amenity', 'leisure', 'natural', 'aeroway', 'shop', 'building', 'public_transport'] as $key) {
            if ($subcategory = $this->text($tags, $key, 80)) {
                break;
            }
        }
        $data = [
            'osm_type' => $type,
            'osm_id' => $id,
            'name' => $name ?? "OSM {$type} {$id}",
            'category_slug' => $category,
            'category_name' => config("geographic.categories.{$category}.name"),
            'place_type' => $subcategory ?? $category,
            'subcategory' => $subcategory,
            'latitude' => (float) $coordinates['lat'],
            'longitude' => (float) $coordinates['lon'],
            'coordinate_source' => $type === 'node' ? 'osm_node' : 'osm_center',
            'address' => $address,
            'opening_hours' => $this->text($tags, 'opening_hours', 2000),
            'website' => $this->website($this->text($tags, 'website', 500) ?? $this->text($tags, 'contact:website', 500)),
            'phone' => $this->text($tags, 'phone', 100) ?? $this->text($tags, 'contact:phone', 100),
            'wikidata_id' => $this->text($tags, 'wikidata', 100),
            'wikipedia' => $this->text($tags, 'wikipedia', 255),
            'source_provider' => 'osm',
            'data_source' => 'osm',
            'source_url' => "https://www.openstreetmap.org/{$type}/{$id}",
            'osm_tags' => $tags,
            'last_synced_at' => now(),
        ];
        $snapshot = $data;
        unset($snapshot['osm_tags'], $snapshot['last_synced_at']);
        $snapshot['missing_name'] = $name === null;
        $snapshot['version'] = $element['version'] ?? null;
        $snapshot['timestamp'] = $element['timestamp'] ?? null;
        $snapshot['accessibility'] = $this->text($tags, 'wheelchair', 100);
        $snapshot['cuisine'] = $this->text($tags, 'cuisine', 255);
        $snapshot['accommodation_type'] = $this->text($tags, 'tourism', 80);
        $snapshot['email'] = $this->text($tags, 'contact:email', 255) ?? $this->text($tags, 'email', 255);
        $data['osm_snapshot'] = $snapshot;

        return $data;
    }

    public function category(array $tags, array $preferredCategories = []): ?string
    {
        $categories = config('geographic.categories', []);
        $order = array_unique(array_merge($preferredCategories, ['museums', 'religious', 'resorts', 'viewpoints'], array_keys($categories)));
        foreach ($order as $slug) {
            $category = $categories[$slug] ?? null;
            if (! is_array($category)) {
                continue;
            }
            foreach ($category['match'] as $key => $values) {
                $value = $tags[$key] ?? null;
                if (is_string($value) && $value !== '' && (in_array('*', $values, true) || in_array($value, $values, true))) {
                    return $slug;
                }
            }
        }

        return null;
    }

    private function text(array $tags, string $key, int $limit): ?string
    {
        $value = $tags[$key] ?? null;
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return mb_substr(trim($value), 0, $limit);
    }

    private function website(?string $value): ?string
    {
        return $value && filter_var($value, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true) ? $value : null;
    }
}
