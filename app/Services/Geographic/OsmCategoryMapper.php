<?php

namespace App\Services\Geographic;

class OsmCategoryMapper
{
    public function map(array $tags): ?array
    {
        foreach (config('osm-import.categories') as $slug => $category) {
            foreach ($category['match'] as $key => $values) {
                $value = $tags[$key] ?? null;
                if (is_string($value) && $value !== '' && $value !== 'no' && (in_array('*', $values, true) || in_array($value, $values, true))) {
                    return ['slug' => $slug, 'name' => $category['name'], 'subcategory' => $value];
                }
            }
        }

        return null;
    }
}
