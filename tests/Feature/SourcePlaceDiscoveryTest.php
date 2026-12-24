<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\Place;
use App\Models\User;
use App\Services\Geographic\OsmImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SourcePlaceDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private function source(): Place
    {
        app(OsmImportService::class)->import(base_path('tests/Fixtures/osm-places.geojsonseq'));

        return Place::where('osm_id', 101)->firstOrFail();
    }

    private function admin(bool $active = true): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => $active]);
    }

    private function assignment(): array
    {
        $destination = Destination::create(['name' => 'Pokhara', 'slug' => 'pokhara', 'destination_type' => 'city', 'country_code' => 'NP', 'is_active' => true]);
        $category = AttractionCategory::create(['name' => 'Museums', 'slug' => 'museums', 'is_active' => true]);

        return ['name' => 'Mountain Museum', 'destination_id' => $destination->id, 'category_id' => $category->id, 'reviewed' => 1];
    }

    public function test_explore_defaults_to_curated_attractions_and_explicit_sources_keep_distinct_links_and_no_save_action(): void
    {
        Http::preventStrayRequests();
        $source = $this->source();
        $this->get(route('geographic.explore', ['catalog' => 'sources', 'category' => 'museums', 'q' => 'Mountain']))
            ->assertOk()->assertSee('Mountain Museum')->assertDontSee('Unreviewed')->assertSee('source_place:'.$source->id)
            ->assertSee(route('geographic.sources.show', $source), false)->assertDontSee('name="destination_id"', false);
        $this->get(route('geographic.sources.show', $source))->assertOk()->assertSee($source->name)->assertSee('cannot be saved to a trip yet')
            ->assertDontSee('/app/saved-places/', false)->assertSee('Names in other languages');
        $this->get(route('geographic.explore'))->assertOk()->assertViewHas('sourceCatalog', false)->assertDontSee('Mountain Museum');
        Http::assertNothingSent();
    }

    public function test_source_api_preserves_original_names_but_prefers_english_and_paginates_filters(): void
    {
        $source = $this->source();
        $this->getJson('/api/osm/places?category=museums&country=np&city=Pokhara&q=Mountain&per_page=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', $source->name)
            ->assertJsonPath('data.0.label', 'Mountain Museum')->assertJsonPath('data.0.record_type', 'source_place')
            ->assertJsonPath('data.0.selection_key', 'source_place:'.$source->id)->assertJsonPath('meta.has_more', false);
        $this->getJson('/api/osm/places?per_page=1')->assertOk()->assertJsonPath('meta.has_more', true);
        $this->getJson('/api/osm/places?per_page=1&page=2')->assertOk()->assertJsonPath('meta.current_page', 2)->assertJsonCount(1, 'data');
        $this->getJson('/api/osm/places?category=museums&city=Unknown')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/osm/places?q=%25')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_source_bounds_markers_are_bounded_and_paginate_and_nearby_uses_source_types(): void
    {
        $source = $this->source();
        config(['geographic.marker_limit' => 1]);
        $bounds = ['south' => -90, 'north' => 90, 'west' => -180, 'east' => 180];
        $first = $this->getJson(route('api.osm.places.bounds', $bounds))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('truncated', true)->json('data.0.selection_key');
        $second = $this->getJson(route('api.osm.places.bounds', $bounds + ['page' => 2]))->assertOk()->assertJsonCount(1, 'data')->json('data.0.selection_key');
        $this->assertNotSame($first, $second);
        $this->getJson(route('api.osm.places.nearby', ['latitude' => $source->latitude, 'longitude' => $source->longitude, 'radius' => 1000, 'category' => 'museums', 'per_page' => 1]))
            ->assertOk()->assertJsonPath('data.0.selection_key', 'source_place:'.$source->id)->assertJsonPath('data.0.distance_meters', 0);
        $this->getJson('/api/osm/places?category=missing')->assertUnprocessable();
    }

    public function test_source_nearby_pagination_stays_within_radius_and_source_details_escape_content(): void
    {
        $source = $this->source();
        $other = $source->replicate();
        $other->fill(['osm_id' => 999, 'latitude' => $source->latitude + 0.001])->save();
        $filters = ['latitude' => $source->latitude, 'longitude' => $source->longitude, 'radius' => 1000, 'category' => 'museums', 'per_page' => 1];
        $this->getJson(route('api.osm.places.nearby', $filters))->assertOk()->assertJsonPath('meta.has_more', true)->assertJsonPath('data.0.id', $source->id);
        $this->getJson(route('api.osm.places.nearby', $filters + ['page' => 2]))->assertOk()->assertJsonPath('meta.has_more', false)->assertJsonPath('data.0.id', $other->id);
        $source->update(['name_en' => '<script>evil()</script>', 'names' => ['en' => '<script>evil()</script>'], 'description' => '<script>evil()</script>', 'website' => 'javascript:evil()']);
        $this->get(route('geographic.sources.show', $source))->assertOk()->assertSee('<script>evil()</script>')->assertDontSee('<script>evil()</script>', false)->assertDontSee('href="javascript:', false);
        $this->actingAs($this->admin())->get(route('admin.geographic.sources.show', $source))->assertOk()->assertDontSee('<script>evil()</script>', false);
    }

    public function test_only_active_admins_can_list_review_promote_or_create_categories(): void
    {
        $source = $this->source();
        $assignment = $this->assignment();
        $index = route('admin.geographic.sources.index');
        $show = route('admin.geographic.sources.show', $source);
        $promote = route('admin.geographic.sources.promote', $source);
        $this->get($index)->assertRedirect(route('login'));
        $this->get($show)->assertRedirect(route('login'));
        $this->post($promote, $assignment)->assertRedirect(route('login'));
        foreach ([User::factory()->create(), $this->admin(false)] as $user) {
            $this->actingAs($user)->get($index)->assertForbidden();
            $this->get($show)->assertForbidden();
            $this->post($promote, $assignment)->assertForbidden();
            $this->post(route('admin.geographic.categories.store'), ['name' => 'Parks', 'slug' => 'parks'])->assertForbidden();
        }
        $this->actingAs($this->admin())->get($index)->assertOk()->assertSee('Mountain Museum');
        $this->get($show)->assertOk()->assertSee('name="destination_id" value="" data-picker-value', false)->assertSee('Choose an attraction category');
        $this->assertDatabaseCount('attractions', 0);
    }

    public function test_explicit_active_assignments_and_review_confirmation_are_required(): void
    {
        $source = $this->source();
        $this->actingAs($this->admin())->postJson(route('admin.geographic.sources.promote', $source), [])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'destination_id', 'category_id', 'reviewed']);
        $assignment = $this->assignment();
        AttractionCategory::findOrFail($assignment['category_id'])->update(['is_active' => false]);
        Destination::findOrFail($assignment['destination_id'])->update(['is_active' => false]);
        $this->postJson(route('admin.geographic.sources.promote', $source), $assignment)->assertUnprocessable()->assertJsonValidationErrors(['destination_id', 'category_id']);
        $this->assertDatabaseCount('attractions', 0);
    }

    public function test_promotion_is_repeatable_preserves_curated_values_and_keeps_source_data_unchanged(): void
    {
        $source = $this->source();
        $original = $source->getAttributes();
        $assignment = $this->assignment();
        $this->actingAs($this->admin())->post(route('admin.geographic.sources.promote', $source), $assignment + ['osm_id' => 5555, 'is_active' => false, 'verification_status' => 'verified'])->assertSessionHasNoErrors()->assertRedirect();
        $attraction = Attraction::sole();
        $this->assertSame($source->osm_type, $attraction->osm_type);
        $this->assertSame($source->id, $attraction->osm_snapshot['source_place_id']);
        $this->assertSame($source->names, $attraction->osm_snapshot['names']);
        $this->assertSame($source->osm_tags, $attraction->osm_tags);
        $this->assertSame('needs_review', $attraction->verification_status);
        $this->assertNull($attraction->entrance_fee);
        $this->assertNull($attraction->estimated_visit_minutes);
        $attraction->update(['name' => 'Curated museum', 'latitude' => 28.22, 'description' => 'Curated copy', 'entrance_fee' => 100, 'is_active' => false]);
        $curated = $attraction->fresh()->getAttributes();
        $otherDestination = Destination::create(['name' => 'Other city', 'slug' => 'other', 'destination_type' => 'city', 'is_active' => true]);
        $otherCategory = AttractionCategory::create(['name' => 'Other category', 'slug' => 'other', 'is_active' => true]);
        $this->post(route('admin.geographic.sources.promote', $source), array_replace($assignment, ['name' => 'Replacement', 'destination_id' => $otherDestination->id, 'category_id' => $otherCategory->id]))->assertRedirect(route('admin.geographic.attractions.edit', $attraction));
        $this->assertDatabaseCount('attractions', 1);
        $this->assertDatabaseCount('admin_activity_logs', 1);
        $this->assertSame($curated, $attraction->fresh()->getAttributes());
        $this->assertSame($original, $source->fresh()->getAttributes());
        $this->assertSame($source->id, $attraction->sourcePlace()->id);
        $this->get(route('admin.geographic.sources.show', $source))->assertOk()->assertSee('already has an attraction');
    }

    public function test_existing_imported_attraction_is_reused_without_changing_its_assignment_or_provenance(): void
    {
        $source = $this->source();
        $assignment = $this->assignment();
        $existing = Attraction::create($assignment + ['slug' => 'existing', 'place_type' => 'attraction', 'osm_type' => $source->osm_type, 'osm_id' => $source->osm_id, 'osm_tags' => ['manual' => 'keep']]);
        $before = $existing->fresh()->getAttributes();
        $this->actingAs($this->admin())->post(route('admin.geographic.sources.promote', $source), $assignment)->assertRedirect(route('admin.geographic.attractions.edit', $existing));
        $this->assertSame($before, $existing->fresh()->getAttributes());
        $this->assertDatabaseCount('attractions', 1);
        $this->assertDatabaseCount('admin_activity_logs', 0);
    }

    public function test_category_creation_unlocks_empty_review_catalog_and_saved_actions_use_attraction_identity(): void
    {
        $source = $this->source();
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.geographic.categories.store'), ['name' => 'Museums', 'slug' => 'museums'])->assertSessionHasNoErrors()->assertRedirect();
        $this->postJson(route('admin.geographic.categories.store'), ['name' => 'Other', 'slug' => 'museums'])->assertUnprocessable();
        $category = AttractionCategory::sole();
        $destination = Destination::create(['name' => 'Pokhara', 'slug' => 'pokhara', 'destination_type' => 'city', 'is_active' => true]);
        // Force a different numeric identity to catch accidental source-ID use.
        Attraction::forceCreate(['id' => 40, 'name' => 'Existing', 'slug' => 'existing', 'destination_id' => $destination->id, 'place_type' => 'attraction']);
        $this->post(route('admin.geographic.sources.promote', $source), ['name' => 'Museum', 'destination_id' => $destination->id, 'category_id' => $category->id, 'reviewed' => 1])->assertRedirect();
        $attraction = $source->attraction();
        $this->assertNotSame($source->id, $attraction->id);
        $this->getJson(route('api.places.show', $attraction))->assertOk()->assertJsonPath('data.selection_key', 'attraction:'.$attraction->id);
        $this->get(route('geographic.sources.show', $source))->assertOk()->assertSee(route('geographic.places.show', $attraction), false)->assertDontSee('action="'.route('traveler.saved-places.store', $source->id).'"', false);
        $traveler = User::factory()->create();
        $this->actingAs($traveler)->postJson(route('traveler.saved-places.store', $attraction))->assertOk();
        $this->assertDatabaseHas('saved_places', ['user_id' => $traveler->id, 'attraction_id' => $attraction->id]);
    }
}
