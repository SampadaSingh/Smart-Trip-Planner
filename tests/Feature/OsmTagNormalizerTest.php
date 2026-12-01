<?php

namespace Tests\Feature;

use App\Services\Geographic\OsmTagNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OsmTagNormalizerTest extends TestCase
{
    public function test_available_tags_are_normalized_without_inventing_planning_data(): void
    {
        $element = ['type' => 'way', 'id' => 123, 'center' => ['lat' => 27.7, 'lon' => 85.3], 'version' => 2, 'timestamp' => '2026-01-01T00:00:00Z',
            'tags' => ['name' => 'Museum', 'tourism' => 'museum', 'historic' => 'building', 'addr:street' => 'Museum Road', 'addr:city' => 'Kathmandu',
                'opening_hours' => 'Mo-Fr 09:00-17:00', 'website' => 'https://example.test', 'contact:phone' => '+977123', 'wheelchair' => 'yes', 'wikidata' => 'Q123', 'wikipedia' => 'en:Museum']];
        $place = app(OsmTagNormalizer::class)->normalize($element);
        $this->assertSame('museums', $place['category_slug']);
        $this->assertSame('osm_center', $place['coordinate_source']);
        $this->assertSame('Museum Road, Kathmandu', $place['address']);
        $this->assertSame('Mo-Fr 09:00-17:00', $place['opening_hours']);
        $this->assertSame('+977123', $place['phone']);
        $this->assertSame('yes', $place['osm_snapshot']['accessibility']);
        $this->assertSame(2, $place['osm_snapshot']['version']);
        $this->assertSame($element['tags'], $place['osm_tags']);
        foreach (['quality_score', 'popularity_score', 'entrance_fee', 'description', 'estimated_visit_minutes', 'image_path'] as $field) {
            $this->assertArrayNotHasKey($field, $place);
        }
        $this->assertSame('historic', app(OsmTagNormalizer::class)->normalize($element, ['historic'])['category_slug']);
    }

    public function test_incomplete_named_and_unnamed_records_retain_explicit_identity_and_missing_data(): void
    {
        $place = app(OsmTagNormalizer::class)->normalize(['type' => 'relation', 'id' => 21, 'center' => ['lat' => 0, 'lon' => 0], 'tags' => ['amenity' => 'toilets', 'website' => 'javascript:alert(1)']]);
        $this->assertSame('OSM relation 21', $place['name']);
        $this->assertTrue($place['osm_snapshot']['missing_name']);
        $this->assertNull($place['opening_hours']);
        $this->assertNull($place['website']);
        $this->assertNull($place['phone']);
        $this->assertSame(0.0, $place['latitude']);
        $this->assertSame('osm_center', $place['coordinate_source']);
    }

    #[DataProvider('categoryTags')]
    public function test_requested_categories_map_to_real_osm_tags(string $expected, array $tags): void
    {
        $result = app(OsmTagNormalizer::class)->normalize(['type' => 'node', 'id' => 1, 'lat' => 27.7, 'lon' => 85.3, 'tags' => $tags]);
        $this->assertSame($expected, $result['category_slug']);
        $this->assertSame('osm_node', $result['coordinate_source']);
    }

    public static function categoryTags(): array
    {
        return [
            ['attractions', ['tourism' => 'attraction']], ['historic', ['historic' => 'monument']], ['museums', ['tourism' => 'museum']],
            ['religious', ['amenity' => 'place_of_worship']], ['religious', ['building' => 'temple']], ['parks', ['leisure' => 'garden']],
            ['viewpoints', ['tourism' => 'viewpoint']], ['nature', ['natural' => 'waterfall']], ['restaurants', ['amenity' => 'restaurant']],
            ['cafes', ['amenity' => 'cafe']], ['hotels', ['tourism' => 'hotel']], ['guesthouses', ['tourism' => 'guest_house']], ['resorts', ['leisure' => 'resort']],
            ['hospitals', ['amenity' => 'hospital']], ['pharmacies', ['amenity' => 'pharmacy']], ['bus_stations', ['amenity' => 'bus_station']],
            ['airports', ['aeroway' => 'aerodrome']], ['shopping', ['shop' => 'mall']], ['entertainment', ['tourism' => 'theme_park']],
            ['toilets', ['amenity' => 'toilets']], ['atms', ['amenity' => 'atm']],
        ];
    }

    #[DataProvider('invalidElements')]
    public function test_invalid_or_irrelevant_elements_are_skipped(array $element): void
    {
        $this->assertNull(app(OsmTagNormalizer::class)->normalize($element));
    }

    public static function invalidElements(): array
    {
        return [[[]], [['type' => 'node', 'id' => -1, 'lat' => 27, 'lon' => 85]],
            [['type' => 'node', 'id' => 1, 'lat' => 91, 'lon' => 85, 'tags' => ['amenity' => 'cafe']]],
            [['type' => 'way', 'id' => 1, 'tags' => ['amenity' => 'cafe']]],
            [['type' => 'node', 'id' => 1, 'lat' => 27, 'lon' => 85, 'tags' => ['public_transport' => 'station', 'railway' => 'station']]],
            [['type' => 'node', 'id' => 1, 'lat' => 27, 'lon' => 85, 'tags' => ['highway' => 'traffic_signals']]]];
    }
}
