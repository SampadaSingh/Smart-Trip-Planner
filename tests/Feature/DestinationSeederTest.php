<?php

namespace Tests\Feature;

use App\Models\Destination;
use Database\Seeders\DestinationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DestinationSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_creates_sourced_nepal_destinations_and_reruns_without_duplicates(): void
    {
        $this->seed(DestinationSeeder::class);
        $this->assertDatabaseCount('destinations', 20);
        $this->assertDatabaseHas('destinations', ['name' => 'Pokhara', 'country_code' => 'NP', 'latitude' => 28.2095380, 'source_url' => 'https://www.openstreetmap.org/node/29922899', 'verified_at' => null, 'is_active' => true]);
        $ids = Destination::orderBy('id')->pluck('id')->all();
        $this->seed(DestinationSeeder::class);
        $this->assertSame($ids, Destination::orderBy('id')->pluck('id')->all());
        $this->assertDatabaseCount('destinations', 20);
    }

    public function test_seed_preserves_existing_sourced_destination_and_administrator_edits(): void
    {
        $existing = Destination::create(['name' => 'Reviewed Pokhara', 'slug' => 'custom-pokhara', 'destination_type' => 'city', 'country_code' => 'NP', 'source_url' => 'https://www.openstreetmap.org/node/29922899', 'latitude' => 28.2, 'longitude' => 84.0, 'description' => 'Reviewed description', 'is_active' => false, 'verified_at' => now()]);
        $before = $existing->fresh()->getRawOriginal();
        $this->seed(DestinationSeeder::class);
        $this->assertSame($before, $existing->fresh()->getRawOriginal());
        $this->assertDatabaseCount('destinations', 20);
    }

    public function test_seed_reuses_existing_city_with_a_different_osm_source(): void
    {
        $city = Destination::create(['name' => 'Kathmandu', 'slug' => 'kathmandu', 'destination_type' => 'city', 'country_code' => 'NP', 'source_url' => 'https://www.openstreetmap.org/relation/12394677', 'is_active' => true]);
        $this->seed(DestinationSeeder::class);
        $this->assertDatabaseCount('destinations', 20);
        $this->assertSame($city->id, Destination::where('name', 'Kathmandu')->sole()->id);
        $this->assertNull($city->fresh()->latitude);
    }
}
