<?php

namespace Tests\Feature;

use App\Models\Place;
use App\Services\Geographic\OsmImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalPlaceSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_autocomplete_and_multilingual_search_filter_category_city_and_paginate(): void
    {
        $this->catalog();
        $this->getJson('/api/osm/places/autocomplete?q=Mountain&locale=en')->assertOk()->assertJsonPath('data.0.label', 'Mountain Museum');
        $this->getJson('/api/osm/places?category=museums&city=Pokhara&per_page=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.names.en', 'Mountain Museum')->assertJsonPath('meta.has_more', false);
        $this->getJson('/api/osm/places?per_page=1')->assertOk()->assertJsonPath('meta.has_more', true);
        $this->getJson('/api/osm/places?q=%27%20OR%201%3D1')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_bounds_and_nearby_use_local_coordinates_with_distance_ranking(): void
    {
        $this->catalog();
        $this->getJson('/api/osm/places/bounds?south=28.20&north=28.22&west=83.98&east=84.0&category=museums')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/osm/places/nearby?latitude=28.211&longitude=83.991&radius=1000&category=museums')->assertOk()->assertJsonPath('data.0.distance_meters', 0)->assertJsonPath('distance_type', 'great_circle');
        $this->getJson('/api/osm/places/nearby?latitude=28.211&longitude=83.991&radius=1&category=cafes')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_unnamed_places_stay_on_the_map_but_are_not_search_results(): void
    {
        $this->catalog();
        Place::where('osm_id', 102)->update(['name' => 'OSM way 102', 'name_en' => null, 'names' => null, 'subcategory' => 'water']);
        $place = Place::where('osm_id', 102)->firstOrFail();
        $area = http_build_query(['south' => $place->latitude - 0.01, 'north' => $place->latitude + 0.01, 'west' => $place->longitude - 0.01, 'east' => $place->longitude + 0.01]);

        $marker = collect($this->getJson('/api/osm/places/bounds?'.$area)->assertOk()->json('data'))->firstWhere('id', $place->id);
        $this->assertSame('Unnamed water', $marker['label']);
        $this->assertTrue($marker['unnamed']);
        $this->assertFalse($marker['selectable']);
        $this->getJson('/api/osm/places?q=OSM')->assertOk()->assertJsonCount(0, 'data');
        $this->assertNotContains($place->id, collect($this->getJson('/api/osm/places')->json('data'))->pluck('id'));
    }

    public function test_details_include_geometry_and_original_tags_with_attribution(): void
    {
        $this->catalog();
        $place = Place::where('osm_id', 102)->firstOrFail();
        $this->getJson('/api/osm/places/'.$place->id)->assertOk()->assertJsonPath('data.geometry.type', 'Polygon')->assertJsonPath('data.osm_tags.leisure', 'park')->assertJsonPath('attribution', '© OpenStreetMap contributors, ODbL');
        $this->getJson('/api/osm/places/999999')->assertNotFound();
    }

    public function test_invalid_search_inputs_return_422(): void
    {
        $this->getJson('/api/osm/places/nearby?latitude=91&longitude=85')->assertUnprocessable();
        $this->getJson('/api/osm/places/bounds?south=29&north=28&west=83&east=85')->assertUnprocessable();
        $this->getJson('/api/osm/places/bounds?south=28')->assertUnprocessable();
        $this->getJson('/api/osm/places?per_page=1000')->assertUnprocessable();
    }

    private function catalog(): void
    {
        app(OsmImportService::class)->import(base_path('tests/Fixtures/osm-places.geojsonseq'));
    }
}
