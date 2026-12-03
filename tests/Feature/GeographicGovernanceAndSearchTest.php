<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\InterestTag;
use App\Models\OsmImportRun;
use App\Models\PlaceAlias;
use App\Models\PlaceDuplicateCandidate;
use App\Models\PlaceMedia;
use App\Models\PlaceReviewTask;
use App\Models\Trip;
use App\Models\User;
use App\Services\Geographic\PlaceMatchingService;
use App\Services\Geographic\PlaceMergeSplitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PlanningCatalogFixture;
use Tests\TestCase;

class GeographicGovernanceAndSearchTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    public function test_authorization_blocks_unauthenticated_traveler_and_inactive_admin_across_all_governance_actions(): void
    {
        $dest = Destination::create(['name' => 'Kathmandu', 'slug' => 'kathmandu', 'destination_type' => 'city', 'country_code' => 'NP', 'is_active' => true]);
        $cat = AttractionCategory::create(['name' => 'Heritage', 'slug' => 'heritage', 'is_active' => true]);
        $a1 = Attraction::create(['destination_id' => $dest->id, 'category_id' => $cat->id, 'name' => 'Place A', 'slug' => 'place-a', 'place_type' => 'attraction', 'latitude' => 27.7, 'longitude' => 85.3]);
        $a2 = Attraction::create(['destination_id' => $dest->id, 'category_id' => $cat->id, 'name' => 'Place B', 'slug' => 'place-b', 'place_type' => 'attraction', 'latitude' => 27.7, 'longitude' => 85.3]);
        $run = OsmImportRun::create(['destination_id' => $dest->id, 'operation' => 'import', 'scope' => [], 'fingerprint' => str_repeat('b', 64), 'status' => 'succeeded']);
        $task = PlaceReviewTask::create(['entity_type' => 'attraction', 'entity_id' => $a1->id, 'task_type' => 'field_conflict', 'field_name' => 'name', 'reason' => 'Conflict']);
        $candidate = PlaceDuplicateCandidate::create(['left_type' => 'attraction', 'left_id' => $a1->id, 'right_type' => 'attraction', 'right_id' => $a2->id, 'confidence_level' => 'strong_match', 'match_score' => 85]);
        $alias = PlaceAlias::create(['entity_type' => 'attraction', 'entity_id' => $a1->id, 'alias' => 'Alias A', 'alias_type' => 'alternate']);
        $media = PlaceMedia::create(['attraction_id' => $a1->id, 'source_url' => 'https://example.org/a.jpg', 'license' => 'CC-BY-4.0', 'creator_name' => 'Photog', 'attribution_text' => 'Photog CC-BY-4.0', 'provider' => 'wikimedia_commons']);

        $routes = [
            ['GET', route('admin.geographic.quality.index')],
            ['POST', route('admin.geographic.quality.run')],
            ['GET', route('admin.geographic.quality.export')],
            ['GET', route('admin.geographic.imports.errors', $run)],
            ['GET', route('admin.geographic.reviews.index')],
            ['POST', route('admin.geographic.reviews.resolve', $task)],
            ['POST', route('admin.geographic.attractions.bulk-approve')],
            ['GET', route('admin.geographic.duplicates.index')],
            ['POST', route('admin.geographic.duplicates.scan')],
            ['GET', route('admin.geographic.duplicates.show', $candidate)],
            ['POST', route('admin.geographic.duplicates.merge', $candidate)],
            ['POST', route('admin.geographic.duplicates.dismiss', $candidate)],
            ['POST', route('admin.geographic.attractions.status', $a1)],
            ['POST', route('admin.geographic.attractions.split', $a1)],
            ['POST', route('admin.geographic.attractions.aliases.store', $a1)],
            ['DELETE', route('admin.geographic.attractions.aliases.destroy', [$a1, $alias])],
            ['POST', route('admin.geographic.attractions.media.store', $a1)],
            ['DELETE', route('admin.geographic.attractions.media.destroy', [$a1, $media])],
        ];

        // 1. Unauthenticated JSON -> 401
        foreach ($routes as [$method, $url]) {
            $this->json($method, $url)->assertUnauthorized();
        }

        // 2. Traveler -> 403
        $traveler = User::factory()->create(['role' => 'traveler', 'is_active' => true]);
        $this->actingAs($traveler);
        foreach ($routes as [$method, $url]) {
            $this->json($method, $url)->assertForbidden();
        }

        // 3. Inactive admin -> 403
        $inactiveAdmin = User::factory()->create(['role' => 'admin', 'is_active' => false]);
        $this->actingAs($inactiveAdmin);
        foreach ($routes as [$method, $url]) {
            $this->json($method, $url)->assertForbidden();
        }
    }

    public function test_merge_and_split_preserve_foreign_keys_aliases_media_and_audit_logs(): void
    {
        $admin = $this->admin();
        $traveler = User::factory()->create();
        $dest = Destination::create(['name' => 'Kathmandu', 'slug' => 'kathmandu', 'destination_type' => 'city', 'country_code' => 'NP', 'is_active' => true]);
        $cat = AttractionCategory::create(['name' => 'Temples', 'slug' => 'temples', 'is_active' => true]);
        $tag = InterestTag::create(['name' => 'Culture', 'slug' => 'culture', 'is_active' => true]);

        $primary = Attraction::create([
            'destination_id' => $dest->id, 'category_id' => $cat->id,
            'name' => 'Pashupatinath Temple', 'slug' => 'pashupatinath-temple',
            'place_type' => 'attraction', 'latitude' => 27.7104, 'longitude' => 85.3487,
            'is_active' => true,
        ]);
        $duplicate = Attraction::create([
            'destination_id' => $dest->id, 'category_id' => $cat->id,
            'name' => 'Pashupati Nath Mandir', 'slug' => 'pashupati-nath-mandir',
            'place_type' => 'attraction', 'latitude' => 27.7105, 'longitude' => 85.3488,
            'description' => 'Sacred Hindu temple on Bagmati River.',
            'is_active' => true,
        ]);

        // Attach saved_places, trip preference, tag, and media to the duplicate before merge
        $traveler->savedPlaces()->attach($duplicate->id);
        $duplicate->tags()->attach($tag->id, ['weight' => '0.8000']);
        $trip = Trip::create([
            'user_id' => $traveler->id, 'destination_id' => $dest->id, 'title' => 'Heritage Trip',
            'start_date' => now()->addDays(5)->toDateString(), 'end_date' => now()->addDays(6)->toDateString(),
            'number_of_travelers' => 1, 'pace_preference' => 'moderate', 'budget_tier' => 'medium',
            'total_budget' => 2000, 'currency_code' => 'NPR', 'status' => 'draft', 'input_revision' => 1,
        ]);
        $trip->attractions()->attach($duplicate->id, ['preference_type' => 'preferred', 'is_selected' => true]);
        PlaceMedia::create([
            'attraction_id' => $duplicate->id, 'source_url' => 'https://example.org/pashupati.jpg',
            'license' => 'CC-BY-SA-4.0', 'creator_name' => 'Creator', 'attribution_text' => 'Creator (CC-BY-SA-4.0)', 'provider' => 'wikimedia_commons',
        ]);

        app(PlaceMatchingService::class)->scanAndRecordCandidates(true);
        $candidate = PlaceDuplicateCandidate::firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.geographic.duplicates.show', $candidate))
            ->assertOk()
            ->assertSee('Pashupatinath Temple')
            ->assertSee('Pashupati Nath Mandir');

        // Merge duplicate into primary via HTTP
        $this->post(route('admin.geographic.duplicates.merge', $candidate), [
            'primary_id' => $primary->id,
            'reason' => 'Confirmed duplicate temple entry',
        ])->assertRedirect(route('admin.geographic.duplicates.index'));

        $this->assertSame($primary->id, $duplicate->fresh()->merged_into_attraction_id);
        $this->assertFalse($duplicate->fresh()->is_active);
        $this->assertSame('Sacred Hindu temple on Bagmati River.', $primary->fresh()->description);
        $this->assertDatabaseHas('saved_places', ['user_id' => $traveler->id, 'attraction_id' => $primary->id]);
        $this->assertDatabaseHas('trip_attraction_preferences', ['trip_id' => $trip->id, 'attraction_id' => $primary->id]);
        $this->assertDatabaseHas('place_media', ['attraction_id' => $primary->id, 'source_url' => 'https://example.org/pashupati.jpg']);
        $this->assertDatabaseHas('place_aliases', ['entity_type' => 'attraction', 'entity_id' => $primary->id, 'alias' => 'Pashupati Nath Mandir']);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'geographic.attraction.merged', 'entity_id' => $primary->id]);

        // Split (restore merged duplicate)
        $this->post(route('admin.geographic.attractions.split', $primary), [
            'child_attraction_id' => $duplicate->id,
            'reason' => 'Separate annex verified',
        ])->assertRedirect(route('admin.geographic.attractions.edit', $duplicate));

        $this->assertNull($duplicate->fresh()->merged_into_attraction_id);
        $this->assertTrue($duplicate->fresh()->is_active);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'geographic.attraction.split', 'entity_id' => $primary->id]);

        // Destination merge safely moves attractions and trips without losing lineage
        $dupDest = Destination::create(['name' => 'Kathmandu City', 'slug' => 'kathmandu-city', 'destination_type' => 'city', 'country_code' => 'NP', 'is_active' => true]);
        $movedAttr = Attraction::create(['destination_id' => $dupDest->id, 'category_id' => $cat->id, 'name' => 'Hanuman Dhoka', 'slug' => 'hanuman-dhoka', 'place_type' => 'attraction', 'latitude' => 27.704, 'longitude' => 85.307]);
        app(PlaceMergeSplitService::class)->mergeDestinations($dest, $dupDest, $admin, 'Consolidate duplicate Kathmandu destination');

        $this->assertSame($dest->id, $movedAttr->fresh()->destination_id);
        $this->assertFalse($dupDest->fresh()->is_active);
        $this->assertSame('archived', $dupDest->fresh()->readiness_status);
        $this->assertDatabaseHas('place_aliases', ['entity_type' => 'destination', 'entity_id' => $dest->id, 'alias' => 'Kathmandu City']);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'geographic.destination.merged', 'entity_id' => $dest->id]);
    }

    public function test_bulk_approval_safety_gate_boundary_checks_media_attribution_and_review_resolution(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        // Complete fixture attraction passes bulk approval
        $complete = PlanningCatalogFixture::attraction('complete-museum');
        $complete->update([
            'source_url' => 'https://example.gov.np/museum',
            'source_provider' => 'official_authority',
            'verification_status' => 'needs_review',
            'readiness_status' => 'needs_review',
        ]);

        // Incomplete attraction (missing description) must block the ENTIRE batch
        $incomplete = Attraction::create([
            'destination_id' => $complete->destination_id,
            'category_id' => $complete->category_id,
            'name' => 'Incomplete Gate',
            'slug' => 'incomplete-gate',
            'place_type' => 'attraction',
            'latitude' => 27.705,
            'longitude' => 85.305,
            'is_active' => true,
        ]);

        $this->post(route('admin.geographic.attractions.bulk-approve'), [
            'attraction_ids' => [$complete->id, $incomplete->id],
            'target_state' => 'published',
        ])->assertSessionHasErrors('bulk');
        $this->assertSame('needs_review', $complete->fresh()->readiness_status);

        // Approve only complete record -> succeeds
        $this->post(route('admin.geographic.attractions.bulk-approve'), [
            'attraction_ids' => [$complete->id],
            'target_state' => 'published',
        ])->assertSessionHasNoErrors();
        $this->assertSame('published', $complete->fresh()->readiness_status);

        // Rejecting requires a reason
        $this->post(route('admin.geographic.attractions.status', $incomplete), [
            'readiness_status' => 'rejected',
        ])->assertSessionHasErrors('reason');
        $this->post(route('admin.geographic.attractions.status', $incomplete), [
            'readiness_status' => 'rejected',
            'reason' => 'Duplicate gate',
        ])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $incomplete->fresh()->readiness_status);
        $this->assertFalse($incomplete->fresh()->is_active);

        // Boundary validation rejects outside-Nepal destination unless confirmed
        $this->postJson(route('admin.geographic.destinations.store'), [
            'name' => 'Invalid Outside',
            'destination_type' => 'city',
            'country_code' => 'NP',
            'latitude' => 48.8566,
            'longitude' => 2.3522,
            'is_active' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('latitude');

        // Legal media requires permission for local thumbnail caching and shows attribution in UI
        $this->postJson(route('admin.geographic.attractions.media.store', $complete), [
            'source_url' => 'https://commons.wikimedia.org/wiki/File:Example.jpg',
            'license' => 'CC-BY-SA-4.0',
            'creator_name' => 'Asha Lama',
            'provider' => 'wikimedia_commons',
            'local_thumbnail_path' => 'storage/thumbs/example.jpg',
            'local_storage_permitted' => 0,
        ])->assertUnprocessable()->assertJsonValidationErrors('local_thumbnail_path');

        $this->post(route('admin.geographic.attractions.media.store', $complete), [
            'source_url' => 'https://commons.wikimedia.org/wiki/File:Example.jpg',
            'license' => 'CC-BY-SA-4.0',
            'creator_name' => 'Asha Lama',
            'provider' => 'wikimedia_commons',
        ])->assertSessionHasNoErrors();

        $this->get(route('geographic.places.show', $complete))
            ->assertOk()
            ->assertSee('Asha Lama')
            ->assertSee('CC-BY-SA-4.0');

        // Review task resolution (keep_current protects value)
        $task = PlaceReviewTask::create([
            'entity_type' => 'attraction',
            'entity_id' => $complete->id,
            'task_type' => 'field_conflict',
            'field_name' => 'phone',
            'current_value' => '+977-1-4440000',
            'proposed_value' => '+977-1-9999999',
            'proposed_provider' => 'osm',
            'reason' => 'Conflict',
        ]);
        $this->post(route('admin.geographic.reviews.resolve', $task), [
            'resolution' => 'keep_current',
            'notes' => 'Verified with official desk',
        ])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $task->fresh()->status);
        $this->assertContains('phone', $complete->fresh()->curated_fields ?? []);
    }

    public function test_search_supports_aliases_transliterations_and_all_traveler_filters_without_inventing_free_or_open(): void
    {
        $dest = Destination::create(['name' => 'Kathmandu', 'slug' => 'kathmandu', 'destination_type' => 'city', 'country_code' => 'NP', 'latitude' => 27.7172, 'longitude' => 85.3240, 'is_active' => true]);
        $cat = AttractionCategory::create(['name' => 'Stupas', 'slug' => 'stupas', 'is_active' => true]);

        // 1. Rich verified attraction with alias, known 0 fee, family/accessible suitability, reviewed daily open hours
        $boudha = Attraction::create([
            'destination_id' => $dest->id,
            'category_id' => $cat->id,
            'name' => 'Boudhanath Stupa',
            'local_name' => 'बौद्धनाथ स्तूप',
            'slug' => 'boudhanath-stupa',
            'place_type' => 'attraction',
            'latitude' => 27.7215,
            'longitude' => 85.3620,
            'estimated_visit_minutes' => 90,
            'indoor_outdoor' => 'outdoor',
            'child_suitability' => 'suitable',
            'elderly_suitability' => 'suitable',
            'mobility_suitability' => 'suitable',
            'entrance_fee' => '0.00',
            'fee_currency' => 'NPR',
            'fee_basis' => 'per_person',
            'fee_source_notes' => 'Known free entry courtyard',
            'hours_status' => 'reviewed',
            'hours_timezone' => 'Asia/Kathmandu',
            'hours_source_notes' => 'Open daily',
            'hours_verified_at' => today(),
            'verification_status' => 'verified',
            'readiness_status' => 'published',
            'quality_score' => 92,
            'is_active' => true,
        ]);
        foreach (range(0, 6) as $d) {
            $boudha->weeklyHours()->create(['day_of_week' => $d, 'opens_at' => '06:00', 'closes_at' => '21:00']);
        }
        PlaceAlias::create([
            'entity_type' => 'attraction',
            'entity_id' => $boudha->id,
            'alias' => 'Bouddhanath',
            'alias_type' => 'transliteration',
        ]);

        // 2. Unverified attraction with NULL fee and NULL/unreviewed hours (must NOT match free_only or open_on!)
        Attraction::create([
            'destination_id' => $dest->id,
            'category_id' => $cat->id,
            'name' => 'Unknown Fee Shrine',
            'slug' => 'unknown-fee-shrine',
            'place_type' => 'attraction',
            'latitude' => 27.7220,
            'longitude' => 85.3630,
            'estimated_visit_minutes' => 240,
            'indoor_outdoor' => 'indoor',
            'entrance_fee' => null,
            'hours_status' => 'unknown',
            'verification_status' => 'unverified',
            'readiness_status' => 'imported',
            'quality_score' => 30,
            'is_active' => true,
        ]);

        // Alias & transliteration search (e.g. searching "बौद्धनाथ" or "Bouddhanath")
        $this->getJson(route('api.places.search', ['q' => 'बौद्धनाथ']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $boudha->id);

        $this->getJson(route('api.places.search', ['q' => 'Bouddhanath']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $boudha->id);

        // Filter combinations: free_only never includes NULL fee; open_on never includes unreviewed hours
        $this->getJson(route('api.places.search', [
            'free_only' => 1,
            'family_friendly' => 1,
            'accessible_only' => 1,
            'elderly_friendly' => 1,
            'indoor_outdoor' => 'outdoor',
            'max_duration_minutes' => 120,
            'verification_status' => 'verified',
            'min_quality_score' => 80,
            'open_on' => today()->toDateString(),
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $boudha->id);

        // Canonical 'yes' suitability values (from UpdateAttractionRequest) also satisfy suitability filters
        $boudha->update([
            'child_suitability' => 'yes',
            'elderly_suitability' => 'yes',
            'mobility_suitability' => 'yes',
        ]);
        $this->getJson(route('api.places.search', [
            'family_friendly' => 1,
            'accessible_only' => 1,
            'elderly_friendly' => 1,
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $boudha->id);
    }
}
