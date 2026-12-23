<?php

namespace App\Services\Planning;

use App\Models\Destination;

/** Finds coordinates for a typed place name in the destination catalog, without asking an outside service. */
final class LocationResolver
{
    /** @return array{label: string, latitude: string, longitude: string}|null */
    public function resolve(?string $text): ?array
    {
        $text = trim((string) preg_replace('/\([^)]*\)/u', ' ', (string) $text));
        // "Thamel, Kathmandu" names its city last, so the first part the catalog knows wins.
        foreach (preg_split('/[,|–—-]+/u', $text) ?: [] as $part) {
            $name = trim((string) preg_replace('/\b(city|centre|center|downtown|nepal)\b/iu', ' ', $part));
            $name = preg_replace('/\s+/u', ' ', $name);
            if (mb_strlen((string) $name) < 3) {
                continue;
            }
            $matches = Destination::where('is_active', true)->whereNotNull('latitude')->whereNotNull('longitude')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->get();
            foreach (['city', 'town', 'village'] as $type) {
                $found = $matches->where('destination_type', $type);
                if ($found->count() === 1) {
                    $place = $found->first();

                    return ['label' => $place->name, 'latitude' => (string) $place->latitude, 'longitude' => (string) $place->longitude];
                }
                if ($found->isNotEmpty()) {
                    // Several places share the name. Guessing would start the trip in the wrong district.
                    break;
                }
            }
        }

        return null;
    }
}
