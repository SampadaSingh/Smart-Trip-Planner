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

    public function test_destinations_only_import_makes_osm_villages_selectable_without_promoting_attractions(): void
    {
        Destination::forceCreate(['name' => 'Pokhara', 'slug' => 'pokhara', 'destination_type' => 'city',
            'country_code' => 'NP', 'is_active' => true, 'latitude' => 28.2096, 'longitude' => 83.9856]);
        $this->place('villages', 'Ghandruk', 'village', 28.376865, 83.807793);
        $this->place('religious', 'Village Temple', 'temple', 28.377, 83.808);

        $this->artisan('catalog:map-places', ['--with-villages' => true, '--destinations-only' => true])->assertSuccessful();

        $this->getJson(route('api.destinations.lookup', ['q' => 'Ghandruk']))->assertOk()
            ->assertJsonPath('data.0.name', 'Ghandruk')->assertJsonPath('data.0.label', 'Ghandruk · Village near Pokhara');
        $this->assertSame(0, Attraction::count());
        $this->artisan('catalog:map-places', ['--with-villages' => true, '--destinations-only' => true])->assertSuccessful();
        $this->assertSame(2, Destination::count());
    }

    public function test_cleanup_archives_organisations_merges_duplicates_and_ranks_generic_names_lower(): void
    {
        $town = Destination::forceCreate(['name' => 'Tansen', 'slug' => 'tansen', 'destination_type' => 'town',
            'country_code' => 'NP', 'is_active' => true, 'latitude' => 27.8663, 'longitude' => 83.5469]);
        $category = AttractionCategory::create(['name' => 'Temples', 'slug' => 'temples-and-religious-sites', 'is_active' => true]);
        $make = fn (string $name, float $lat, int $osmId) => Attraction::forceCreate(['destination_id' => $town->id, 'category_id' => $category->id,
            'name' => $name, 'slug' => 'a-'.$osmId, 'place_type' => 'attraction', 'latitude' => $lat, 'longitude' => 83.547,
            'osm_type' => 'node', 'osm_id' => $osmId, 'source_provider' => 'osm', 'data_source' => 'osm',
            'readiness_status' => 'imported', 'verification_status' => 'unverified', 'is_active' => true, 'quality_score' => 30]);
        $make('Rotary Club', 27.866, 1);
        $make('Tharu Museum and Information Foundation', 27.867, 2);
        $first = $make('Amar Narayan Temple', 27.868, 3);
        $twin = $make('Amar Narayan Temple', 27.869, 4);
        $generic = $make('Shiva Mandir', 27.870, 5);
        $distinct = $make('Bhagwati Temple Palpa Durbar', 27.871, 6);

        $this->artisan('catalog:map-places', ['--cleanup' => true])->assertSuccessful();

        $this->assertSame('archived', Attraction::where('name', 'Rotary Club')->value('readiness_status'));
        $this->assertSame('imported', Attraction::where('osm_id', 2)->value('readiness_status'));
        $this->assertSame($first->id, (int) $twin->fresh()->merged_into_attraction_id);
        $this->assertNull($first->fresh()->merged_into_attraction_id);
        $this->assertLessThan((float) $distinct->fresh()->quality_score, (float) $generic->fresh()->quality_score);
    }
}
