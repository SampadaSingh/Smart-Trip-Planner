<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Services\Geographic\NearbyPlacesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class NearbyPlacesServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_nearby_places_are_sorted_by_great_circle_distance_with_active_filters(): void
    {
        $destination = $this->destination();
        $category = AttractionCategory::create(['name' => 'Cafes', 'slug' => 'cafes']);
        $far = $this->place($destination, 'far', 27.72, 85.3, ['category_id' => $category->id]);
        $near = $this->place($destination, 'near', 27.701, 85.3, ['category_id' => $category->id]);
        $this->place($destination, 'inactive', 27.7001, 85.3, ['is_active' => false, 'category_id' => $category->id]);
        $this->place($destination, 'wrong-category', 27.7001, 85.3);
        $this->place($destination, 'outside', 28, 85.3, ['category_id' => $category->id]);
        $results = app(NearbyPlacesService::class)->search(27.7, 85.3, 5000, ['category' => 'cafes']);
        $this->assertSame([$near->id, $far->id], array_map(fn ($place) => $place->id, $results['data']));
        $this->assertEqualsWithDelta(111.2, $results['data'][0]->distance_meters, 0.1);
        $this->assertSame('great_circle', $results['data'][0]->distance_type);
        $this->assertFalse($results['truncated']);
        $filtered = app(NearbyPlacesService::class)->search(27.7, 85.3, 5000, ['category' => 'cafes', 'q' => 'near']);
        $this->assertSame([$near->id], array_map(fn ($place) => $place->id, $filtered['data']));
    }

    public function test_antimeridian_and_polar_searches_do_not_lose_valid_nearby_places(): void
    {
        $destination = $this->destination();
        $crossing = $this->place($destination, 'crossing', 0, -179.99);
        $pole = $this->place($destination, 'pole', 89.999, -120);
        $service = app(NearbyPlacesService::class);
        $this->assertSame($crossing->id, $service->search(0, 179.99, 5000)['data'][0]->id);
        $this->assertSame($crossing->id, $service->search(0, -179.98, 5000)['data'][0]->id);
        $this->assertSame($pole->id, $service->search(90, 60, 5000)['data'][0]->id);
    }

    public function test_candidate_and_result_caps_are_reported_and_inactive_catalog_filters_return_empty(): void
    {
        config(['geographic.max_nearby_candidates' => 2]);
        $destination = $this->destination();
        $category = AttractionCategory::create(['name' => 'Museums', 'slug' => 'museums', 'is_active' => false]);
        $this->place($destination, 'one', 27.7, 85.3, ['category_id' => $category->id]);
        $this->place($destination, 'two', 27.701, 85.3);
        $this->place($destination, 'three', 27.702, 85.3);
        $service = app(NearbyPlacesService::class);
        $result = $service->search(27.7, 85.3, 1000, ['limit' => 1]);
        $this->assertCount(1, $result['data']);
        $this->assertTrue($result['truncated']);
        $this->assertSame([], $service->search(27.7, 85.3, 1000, ['category_id' => $category->id])['data']);
        $destination->update(['is_active' => false]);
        $this->assertSame([], $service->search(27.7, 85.3, 1000)['data']);
    }

    public function test_invalid_radius_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(NearbyPlacesService::class)->search(27.7, 85.3, 25001);
    }

    private function destination(): Destination
    {
        return Destination::create(['name' => 'Test destination', 'slug' => 'test-destination', 'destination_type' => 'city']);
    }

    private function place(Destination $destination, string $slug, float $lat, float $lng, array $extra = []): Attraction
    {
        return Attraction::create(array_merge(['destination_id' => $destination->id, 'name' => $slug, 'slug' => $slug, 'place_type' => 'attraction', 'latitude' => $lat, 'longitude' => $lng], $extra));
    }
}
