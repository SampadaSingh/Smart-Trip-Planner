<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use App\Models\Destination;
use App\Models\Place;

/**
 * A short description of an imported map place, written only from what the record holds: its type,
 * its position and the few optional tags. Nothing about history, quality or access is assumed.
 */
final class SourcePlaceSummary
{
    private const WORSHIP = ['hindu' => 'Hindu temple', 'buddhist' => 'Buddhist shrine or monastery', 'christian' => 'Christian church', 'muslim' => 'Mosque'];

    private const TYPES = ['viewpoint' => 'Viewpoint', 'museum' => 'Museum', 'gallery' => 'Gallery', 'attraction' => 'Local attraction',
        'hotel' => 'Hotel', 'guest_house' => 'Guest house', 'hostel' => 'Hostel', 'restaurant' => 'Restaurant', 'cafe' => 'Café',
        'bar' => 'Bar', 'park' => 'Park', 'garden' => 'Garden'];

    public function describe(Place $place, ?Destination $near = null): string
    {
        if (filled($place->description)) {
            return trim($place->description);
        }
        $tags = $place->osm_tags ?? [];
        $type = match (true) {
            ($tags['amenity'] ?? null) === 'place_of_worship' => self::WORSHIP[$tags['religion'] ?? ''] ?? 'Place of worship',
            str_contains($tags['bridge:structure'] ?? '', 'suspension') => 'Suspension bridge',
            default => self::TYPES[$tags['tourism'] ?? ''] ?? self::TYPES[$tags['amenity'] ?? ''] ?? self::TYPES[$place->subcategory ?? '']
                ?? ($place->category?->name ?? 'Place'),
        };

        $summary = $type.$this->position($place, $near).'.';
        if (is_numeric($tags['ele'] ?? null)) {
            $summary .= ' Elevation about '.number_format((float) $tags['ele']).' m.';
        }
        if (filled($tags['cuisine'] ?? null)) {
            $summary .= ' Serves '.str_replace([';', '_'], [', ', ' '], $tags['cuisine']).' food.';
        }
        if (($tags['fee'] ?? null) === 'yes') {
            $summary .= ' There is an entry fee.';
        }

        return $summary;
    }

    /** @return list<string> Only what the record says is there. */
    public function features(Place $place): array
    {
        $tags = $place->osm_tags ?? [];

        return array_keys(array_filter([
            'Wheelchair accessible' => ($tags['wheelchair'] ?? null) === 'yes',
            'Toilets' => ($tags['toilets'] ?? null) === 'yes',
            'Drinking water' => ($tags['drinking_water'] ?? null) === 'yes',
            'Outdoor seating' => ($tags['outdoor_seating'] ?? null) === 'yes',
            'Internet access' => in_array($tags['internet_access'] ?? null, ['yes', 'wlan'], true),
        ]));
    }

    /** OpenStreetMap writes hours as "Mo-Su 09:00-22:00". */
    public function hours(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        return trim($value) === '24/7' ? 'Open 24 hours' : strtr($value, ['Mo-Su' => 'Daily', 'Mo' => 'Mon', 'Tu' => 'Tue',
            'We' => 'Wed', 'Th' => 'Thu', 'Fr' => 'Fri', 'Sa' => 'Sat', 'Su' => 'Sun', 'PH' => 'Public holidays']);
    }

    private function position(Place $place, ?Destination $near): string
    {
        if ($near?->latitude === null || $near->longitude === null) {
            return filled($place->city) ? ' in '.$place->city : '';
        }
        $lat = (float) $near->latitude;
        $lng = (float) $near->longitude;
        $km = Haversine::kilometers($lat, $lng, (float) $place->latitude, (float) $place->longitude);
        if ($km < 0.3) {
            return ' in '.$near->name;
        }
        $angle = rad2deg(atan2(((float) $place->longitude - $lng) * cos(deg2rad($lat)), (float) $place->latitude - $lat));
        $direction = ['north', 'north-east', 'east', 'south-east', 'south', 'south-west', 'west', 'north-west'][((int) round($angle / 45) + 8) % 8];

        return ' about '.number_format($km, 1).' km '.$direction.' of '.$near->name;
    }
}
