<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\InterestTag;
use App\Models\Place;
use App\Models\PlaceCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MapCatalogPlacesTest extends TestCase
{
    use RefreshDatabase;

    private int $osmId = 5000;

    private function place(string $category, string $name, string $subcategory, float $lat, float $lng, array $tags = []): Place
    {
        $group = PlaceCategory::firstOrCreate(['slug' => $category], ['name' => ucfirst($category)]);

        return Place::forceCreate(['place_category_id' => $group->id, 'osm_type' => 'node', 'osm_id' => ++$this->osmId, 'name' => $name,
            'subcategory' => $subcategory, 'latitude' => $lat, 'longitude' => $lng, 'country_code' => 'NP', 'coordinate_source' => 'osm_node',
            'osm_tags' => $tags + ['name' => $name], 'is_stale' => false,
            'geometry' => ['type' => 'Point', 'coordinates' => [$lng, $lat]], 'geometry_rank' => 1, 'imported_at' => now(), 'last_synced_at' => now()]);
    }

    public function test_maps_towns_to_destinations_and_sights_to_provisional_attractions(): void
    {
        foreach (['temples-and-religious-sites', 'viewpoints', 'lakes-and-natural-sites'] as $slug) {
            AttractionCategory::create(['name' => $slug, 'slug' => $slug, 'is_active' => true]);
        }
        InterestTag::create(['name' => 'Pilgrimage', 'slug' => 'spiritual-pilgrimage', 'is_active' => true]);
        Destination::forceCreate(['name' => 'Pokhara', 'slug' => 'pokhara', 'destination_type' => 'city',
            'country_code' => 'NP', 'is_active' => true, 'latitude' => 28.2096, 'longitude' => 83.9856]);

        $this->place('cities', 'Pokhara', 'city', 28.2095, 83.9914);
        $this->place('cities', 'Tansen', 'town', 27.8663, 83.5469);
        $this->place('religious', 'Amar Narayan Temple', 'temple', 27.8670, 83.5470);
        $this->place('religious', 'Mandir', 'place_of_worship', 27.8671, 83.5471);
        $this->place('nature', 'Begnas Lake', 'water', 28.1700, 84.1000, ['water' => 'lake']);
        $this->place('nature', 'Seti River', 'water', 28.2000, 83.9900, ['water' => 'river']);
        $this->place('restaurants', 'Lakeside Cafe', 'restaurant', 28.2100, 83.9600);

        $this->artisan('catalog:map-places', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(1, Destination::count());
        $this->assertSame(0, Attraction::count());

        $this->artisan('catalog:map-places')->assertSuccessful();

        // Pokhara already exists under a different OSM element, so only Tansen is new.
        $this->assertSame(['Pokhara', 'Tansen'], Destination::orderBy('name')->pluck('name')->all());
        $tansen = Destination::where('name', 'Tansen')->firstOrFail();
        $this->assertSame('imported', $tansen->readiness_status);

        $this->assertSame(['Amar Narayan Temple', 'Begnas Lake'], Attraction::orderBy('name')->pluck('name')->all());
        $temple = Attraction::where('name', 'Amar Narayan Temple')->firstOrFail();
        $this->assertSame($tansen->id, $temple->destination_id);
        $this->assertSame('imported', $temple->readiness_status);
        $this->assertSame('unverified', $temple->verification_status);
        $this->assertSame(45, (int) $temple->estimated_visit_minutes);
        $this->assertNull($temple->entrance_fee);
        $this->assertTrue($temple->tags()->where('slug', 'spiritual-pilgrimage')->exists());

        // Re-running does not duplicate anything.
        $this->artisan('catalog:map-places')->assertSuccessful();
        $this->assertSame(2, Destination::count());
        $this->assertSame(2, Attraction::count());
    }
}
