<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\InterestTag;
use App\Models\Place;
use App\Models\PlaceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromoteNearbyPlacesTest extends TestCase
{
    use RefreshDatabase;

    private int $osmId = 1000;

    private function destination(string $name, float $lat, float $lng): Destination
    {
        return Destination::forceCreate(['name' => $name, 'slug' => strtolower($name), 'destination_type' => 'city',
            'country_code' => 'NP', 'is_active' => true, 'latitude' => $lat, 'longitude' => $lng]);
    }

    private function place(string $name, string $subcategory, float $lat, float $lng, array $tags = []): Place
    {
        $category = PlaceCategory::firstOrCreate(['slug' => 'religious'], ['name' => 'Religious sites']);

        return Place::forceCreate(['place_category_id' => $category->id, 'osm_type' => 'node', 'osm_id' => ++$this->osmId, 'name' => $name, 'subcategory' => $subcategory,
            'latitude' => $lat, 'longitude' => $lng, 'country_code' => 'NP', 'coordinate_source' => 'osm_node',
            'osm_tags' => $tags + ['name' => $name], 'is_stale' => false,
            'geometry' => ['type' => 'Point', 'coordinates' => [$lng, $lat]], 'geometry_rank' => 1, 'imported_at' => now(), 'last_synced_at' => now()]);
    }

    private function catalog(): void
    {
        User::factory()->create(['role' => 'admin', 'is_active' => true]);
        foreach (['temples-and-religious-sites', 'viewpoints', 'heritage-and-monuments', 'parks-and-gardens', 'museums'] as $slug) {
            AttractionCategory::create(['name' => $slug, 'slug' => $slug, 'is_active' => true]);
        }
        InterestTag::create(['name' => 'Pilgrimage', 'slug' => 'spiritual-pilgrimage', 'is_active' => true]);
    }

    public function test_promotes_notable_places_and_skips_generic_commercial_and_far_ones(): void
    {
        $this->catalog();
        $town = $this->destination('Nepalgunj', 28.0589, 81.6258);
        $this->destination('Kohalpur', 28.1987, 81.6909);
        $this->place('Bageshwori Temple', 'place_of_worship', 28.0600, 81.6270, ['wikidata' => 'Q1']);
        $this->place('Rapti View Point', 'viewpoint', 28.0610, 81.6280);
        $this->place('Mandir', 'place_of_worship', 28.0620, 81.6260);
        $this->place('Banke Tour And Travels Pvt Ltd', 'attraction', 28.0590, 81.6250);
        $this->place('Kohalpur Shiva Temple', 'place_of_worship', 28.1980, 81.6900);
        $this->place('Far Away Temple', 'place_of_worship', 28.6, 81.6258);

        $this->artisan('catalog:promote-nearby', ['--destination' => ['Nepalgunj'], '--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, Attraction::count());

        $this->artisan('catalog:promote-nearby', ['--destination' => ['Nepalgunj']])->assertSuccessful();

        $promoted = Attraction::where('destination_id', $town->id)->pluck('name')->sort()->values()->all();
        $this->assertSame(['Bageshwori Temple', 'Rapti View Point'], $promoted);
        $temple = Attraction::where('name', 'Bageshwori Temple')->firstOrFail();
        $this->assertSame('needs_review', $temple->readiness_status);
        $this->assertSame('needs_review', $temple->verification_status);
        $this->assertSame('Q1', $temple->wikidata_id);
        $this->assertLessThanOrEqual(55, (float) $temple->quality_score);
        $this->assertTrue($temple->tags()->where('slug', 'spiritual-pilgrimage')->exists());

        // Re-running is idempotent once the destination reaches its target or has no further candidates.
        $this->artisan('catalog:promote-nearby', ['--destination' => ['Nepalgunj']])->assertSuccessful();
        $this->assertSame(2, Attraction::count());
    }

    public function test_reviewed_attractions_are_never_downgraded_and_full_destinations_are_skipped(): void
    {
        $this->catalog();
        $town = $this->destination('Tansen', 27.8663, 83.5469);
        $place = $this->place('Amar Narayan Temple', 'temple', 27.8670, 83.5470, ['wikidata' => 'Q2']);
        $this->place('Shreenagar Danda', 'viewpoint', 27.8700, 83.5500);

        $this->artisan('catalog:promote-nearby', ['--destination' => ['Tansen'], '--min' => 1])->assertSuccessful();
        $this->assertSame(1, Attraction::count());
        $first = Attraction::firstOrFail();
        $this->assertSame($place->osm_id, (int) $first->osm_id);
        $first->forceFill(['readiness_status' => 'published', 'verification_status' => 'verified'])->save();

        $this->artisan('catalog:promote-nearby', ['--destination' => ['Tansen'], '--min' => 1])->assertSuccessful();
        $this->assertSame(1, Attraction::where('destination_id', $town->id)->count());
        $this->assertSame('published', $first->fresh()->readiness_status);
    }
}
