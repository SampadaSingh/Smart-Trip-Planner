<?php

namespace Tests\Unit;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\PlaceMedia;
use App\Services\Geographic\DataQualityScoreService;
use App\Services\Geographic\FactBackedDescriptionService;
use App\Services\Geographic\NepalBoundaryValidator;
use App\Services\Geographic\PlaceMatchingService;
use App\Services\Geographic\PlaceNameNormalizer;
use App\Services\Geographic\SourcePrecedenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NepalGeographicServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_name_normalizer_handles_unicode_whitespace_devanagari_transliterations_and_slugs(): void
    {
        $normalizer = new PlaceNameNormalizer;

        $this->assertSame('Pashupatinath Temple', $normalizer->canonicalName("  pashupatinath   temple\u{00A0}"));
        $this->assertTrue($normalizer->hasInconsistentCapitalization('boudhanath stupa'));
        $this->assertTrue($normalizer->hasInconsistentCapitalization('SWAYAMBHUNATH TEMPLE'));
        $this->assertFalse($normalizer->hasInconsistentCapitalization('Kathmandu Durbar Square'));
        $this->assertTrue($normalizer->isSyntheticFallbackName('OSM node 12345'));

        $latin = $normalizer->devanagariToLatin('बौद्धनाथ मन्दिर');
        $this->assertStringContainsStringIgnoringCase('Boudha', $latin);
        $this->assertSame('boudhanath-mandir', $normalizer->slug('बौद्धनाथ मन्दिर'));

        // Transliteration variants collapse to matching keys
        $this->assertSame(
            $normalizer->transliterationKey('Bouddhanath Stupa'),
            $normalizer->transliterationKey('Boudhanath Stoopa')
        );
        $this->assertSame(
            $normalizer->transliterationKey('Swayambhunath Mandir'),
            $normalizer->transliterationKey('Swoyambhunath Mandeer')
        );
        $this->assertGreaterThan(0.9, $normalizer->similarity('Bouddhanath', 'बौद्धनाथ'));
    }

    public function test_nepal_boundary_validator_distinguishes_inside_border_invalid_and_outside_points(): void
    {
        $validator = new NepalBoundaryValidator;

        $kathmandu = $validator->validate(27.7172, 85.3240);
        $this->assertTrue($kathmandu['valid_coordinates']);
        $this->assertTrue($kathmandu['in_nepal']);
        $this->assertSame('valid', $kathmandu['status']);

        $pokhara = $validator->validate(28.2096, 83.9856);
        $this->assertTrue($pokhara['in_nepal']);

        $paris = $validator->validate(48.8566, 2.3522);
        $this->assertTrue($paris['valid_coordinates']);
        $this->assertFalse($paris['in_nepal']);
        $this->assertSame('outside_nepal', $paris['status']);
        $this->assertGreaterThan(5000, $paris['distance_to_nepal_km']);

        $invalid = $validator->validate(91.5, 85.3);
        $this->assertFalse($invalid['valid_coordinates']);
        $this->assertSame('invalid_coordinates', $invalid['status']);
    }

    public function test_source_precedence_protects_human_reviewed_and_higher_precedence_fields(): void
    {
        $destination = Destination::create([
            'name' => 'Kathmandu',
            'slug' => 'kathmandu',
            'destination_type' => 'city',
            'country_code' => 'NP',
            'latitude' => 27.7172,
            'longitude' => 85.3240,
            'is_active' => true,
        ]);
        $attraction = Attraction::create([
            'destination_id' => $destination->id,
            'name' => 'Patan Museum',
            'slug' => 'patan-museum',
            'place_type' => 'museum',
            'latitude' => 27.6730,
            'longitude' => 85.3250,
            'opening_hours' => '10:00-17:00 (Official)',
            'curated_fields' => ['opening_hours'],
            'is_active' => true,
        ]);

        $service = app(SourcePrecedenceService::class);

        // Lower-confidence OSM cannot overwrite human-curated opening_hours; creates review task instead
        $blocked = $service->applyFieldUpdate($attraction, 'opening_hours', '09:00-16:00 (OSM)', [
            'provider' => 'osm',
            'source_url' => 'https://www.openstreetmap.org/node/100',
            'source_license' => 'ODbL-1.0',
            'confidence_score' => 70,
        ]);
        $this->assertFalse($blocked['applied']);
        $this->assertSame('preserved_human_reviewed', $blocked['reason']);
        $this->assertNotNull($blocked['review_task_id']);
        $this->assertSame('10:00-17:00 (Official)', $attraction->fresh()->opening_hours);
        $this->assertDatabaseHas('place_review_tasks', [
            'id' => $blocked['review_task_id'],
            'entity_type' => 'attraction',
            'entity_id' => $attraction->id,
            'field_name' => 'opening_hours',
            'status' => 'pending',
        ]);

        // Official authority precedes OSM for entrance_fee (when not human-curated yet)
        $first = $service->applyFieldUpdate($attraction, 'entrance_fee', '1000.00', [
            'provider' => 'official_authority',
            'source_url' => 'https://patanmuseum.gov.np/tickets',
            'source_license' => 'Official-Authority',
            'confidence_score' => 95,
        ]);
        $this->assertTrue($first['applied']);
        $this->assertSame('1000.00', (string) $attraction->fresh()->entrance_fee);

        // Lower-precedence OSM cannot overwrite Official Authority entrance_fee
        $lower = $service->applyFieldUpdate($attraction->fresh(), 'entrance_fee', '500.00', [
            'provider' => 'osm',
            'source_url' => 'https://www.openstreetmap.org/node/100',
            'source_license' => 'ODbL-1.0',
            'confidence_score' => 65,
        ]);
        $this->assertFalse($lower['applied']);
        $this->assertSame('lower_precedence_review_queued', $lower['reason']);
        $this->assertSame('1000.00', (string) $attraction->fresh()->entrance_fee);

        // Lower-precedence equivalent decimal value with differing trailing zeros does not queue a false conflict
        $trailingZeroSame = $service->applyFieldUpdate($attraction->fresh(), 'entrance_fee', 1000, [
            'provider' => 'ntb',
            'source_url' => 'https://ntb.gov.np/tickets',
            'confidence_score' => 80,
        ]);
        $this->assertTrue($trailingZeroSame['applied']);
        $this->assertNull($trailingZeroSame['review_task_id']);

        // Wikidata leads wikidata_id over OSM
        $this->assertGreaterThan(
            $service->rank('wikidata_id', 'osm'),
            $service->rank('wikidata_id', 'wikidata')
        );
        // OSM leads geometry over Wikidata
        $this->assertGreaterThan(
            $service->rank('latitude', 'wikidata'),
            $service->rank('latitude', 'osm')
        );
    }

    public function test_place_matcher_blocks_unsafe_automatic_merges_and_flags_conflicts(): void
    {
        $kathmandu = Destination::create(['name' => 'Kathmandu', 'slug' => 'kathmandu', 'destination_type' => 'city', 'country_code' => 'NP', 'is_active' => true]);
        $pokhara = Destination::create(['name' => 'Pokhara', 'slug' => 'pokhara', 'destination_type' => 'city', 'country_code' => 'NP', 'is_active' => true]);
        $templeCat = AttractionCategory::create(['name' => 'Temples', 'slug' => 'temples', 'is_active' => true]);
        $museumCat = AttractionCategory::create(['name' => 'Museums', 'slug' => 'museums', 'is_active' => true]);

        $matcher = app(PlaceMatchingService::class);

        // 1. Exact/strong match when same Wikidata + close coordinates -> auto-merge allowed
        $a = Attraction::create(['destination_id' => $kathmandu->id, 'category_id' => $templeCat->id, 'name' => 'Boudhanath Stupa', 'slug' => 'boudha-1', 'place_type' => 'attraction', 'latitude' => 27.7215, 'longitude' => 85.3620, 'osm_type' => 'node', 'osm_id' => 111, 'wikidata_id' => 'Q663760']);
        $b = Attraction::create(['destination_id' => $kathmandu->id, 'category_id' => $templeCat->id, 'name' => 'Bouddhanath', 'slug' => 'boudha-2', 'place_type' => 'attraction', 'latitude' => 27.7216, 'longitude' => 85.3621, 'osm_type' => 'way', 'osm_id' => 222, 'wikidata_id' => 'Q663760']);
        $exact = $matcher->compare($a, $b);
        $this->assertSame('exact_match', $exact['confidence_level']);
        $this->assertTrue($exact['can_auto_merge']);

        // 2. Blocked when coordinates are far apart
        $far = Attraction::create(['destination_id' => $pokhara->id, 'category_id' => $templeCat->id, 'name' => 'Boudhanath Stupa', 'slug' => 'boudha-pokhara', 'place_type' => 'attraction', 'latitude' => 28.2096, 'longitude' => 83.9856]);
        $farAssessment = $matcher->compare($a, $far);
        $this->assertFalse($farAssessment['can_auto_merge']);
        $this->assertContains('coordinates_far_apart', $farAssessment['blocking_reasons']);

        // 3. Blocked when categories differ
        $diffCat = Attraction::create(['destination_id' => $kathmandu->id, 'category_id' => $museumCat->id, 'name' => 'Boudhanath', 'slug' => 'boudha-museum', 'place_type' => 'attraction', 'latitude' => 27.7216, 'longitude' => 85.3621]);
        $catAssessment = $matcher->compare($a, $diffCat);
        $this->assertFalse($catAssessment['can_auto_merge']);
        $this->assertContains('incompatible_categories', $catAssessment['blocking_reasons']);

        // 4. Blocked when subfeatures differ (viewpoint vs temple/entrance/museum)
        $gate = Attraction::create(['destination_id' => $kathmandu->id, 'category_id' => $templeCat->id, 'name' => 'Boudhanath Entrance Gate', 'slug' => 'boudha-gate', 'place_type' => 'attraction', 'latitude' => 27.7214, 'longitude' => 85.3618]);
        $subAssessment = $matcher->compare($a, $gate);
        $this->assertFalse($subAssessment['can_auto_merge']);
        $this->assertContains('distinct_subfeature_or_complex', $subAssessment['blocking_reasons']);

        // 5. Blocked when one is a destination/district and the other is an attraction
        $cross = $matcher->compare($kathmandu, $a);
        $this->assertFalse($cross['can_auto_merge']);
        $this->assertContains('district_or_region_vs_attraction', $cross['blocking_reasons']);

        // 6. Blocked when official sources contradict each other
        $diffOfficial = Attraction::create(['destination_id' => $kathmandu->id, 'category_id' => $templeCat->id, 'name' => 'Boudhanath Stupa', 'slug' => 'boudha-official-2', 'place_type' => 'attraction', 'latitude' => 27.7215, 'longitude' => 85.3620, 'official_source_id' => 'AUTH-99']);
        $a->update(['official_source_id' => 'AUTH-01']);
        $officialAssessment = $matcher->compare($a->fresh(), $diffOfficial);
        $this->assertFalse($officialAssessment['can_auto_merge']);
        $this->assertContains('contradicting_official_sources', $officialAssessment['blocking_reasons']);
    }

    public function test_quality_score_and_fact_backed_descriptions_never_invent_claims(): void
    {
        $dest = Destination::create(['name' => 'Bhaktapur', 'slug' => 'bhaktapur', 'destination_type' => 'heritage_area', 'country_code' => 'NP', 'latitude' => 27.6710, 'longitude' => 85.4298, 'is_active' => true]);
        $cat = AttractionCategory::create(['name' => 'Heritage', 'slug' => 'heritage', 'is_active' => true]);

        $incomplete = Attraction::create([
            'destination_id' => $dest->id,
            'category_id' => $cat->id,
            'name' => 'OSM node 555',
            'slug' => 'osm-node-555',
            'place_type' => 'attraction',
            'latitude' => 27.671,
            'longitude' => 85.429,
            'is_active' => true,
        ]);

        $scores = app(DataQualityScoreService::class);
        $evalIncomplete = $scores->evaluateAttraction($incomplete);
        $this->assertLessThan(35, $evalIncomplete['score']);
        $this->assertFalse($evalIncomplete['passes_safe_bulk_approval']);
        $this->assertContains('synthetic_placeholder_name', $evalIncomplete['bulk_approval_blockers']);
        $this->assertContains('missing_description', $evalIncomplete['bulk_approval_blockers']);

        $complete = Attraction::create([
            'destination_id' => $dest->id,
            'category_id' => $cat->id,
            'name' => 'Nyatapola Temple',
            'slug' => 'nyatapola-temple',
            'place_type' => 'attraction',
            'subcategory' => 'temple',
            'latitude' => 27.6713,
            'longitude' => 85.4293,
            'coordinate_source' => 'administrator',
            'coordinates_verified_at' => today(),
            'description' => 'Five-tiered pagoda temple in Taumadhi Square.',
            'short_description' => 'Iconic five-story pagoda in Bhaktapur.',
            'visitor_notes' => 'Respect local worship rules.',
            'accessibility_notes' => 'Steep stone steps.',
            'indoor_outdoor' => 'outdoor',
            'website' => 'https://bhaktapur.gov.np',
            'phone' => '+977-1-6610000',
            'estimated_visit_minutes' => 45,
            'duration_source_notes' => 'Verified site timing',
            'entrance_fee' => '1800.00',
            'fee_currency' => 'NPR',
            'fee_basis' => 'per_person',
            'fee_source_notes' => 'Bhaktapur Municipality heritage zone fee',
            'fee_verified_at' => today(),
            'hours_status' => 'reviewed',
            'hours_timezone' => 'Asia/Kathmandu',
            'hours_source_notes' => 'Daily daylight hours',
            'hours_verified_at' => today(),
            'source_provider' => 'official_authority',
            'source_url' => 'https://bhaktapur.gov.np/nyatapola',
            'source_license' => 'Official-Authority',
            'last_verified_at' => today(),
            'is_active' => true,
        ]);
        foreach (range(0, 6) as $d) {
            $complete->weeklyHours()->create(['day_of_week' => $d, 'opens_at' => '06:00', 'closes_at' => '20:00']);
        }
        PlaceMedia::create([
            'attraction_id' => $complete->id,
            'source_url' => 'https://upload.wikimedia.org/example.jpg',
            'license' => 'CC-BY-SA-4.0',
            'creator_name' => 'Nepal Photographer',
            'attribution_text' => 'Photo by Nepal Photographer (CC-BY-SA-4.0)',
            'provider' => 'wikimedia_commons',
            'is_primary' => true,
            'is_active' => true,
        ]);

        $evalComplete = $scores->evaluateAttraction($complete->fresh());
        $this->assertGreaterThanOrEqual(90, $evalComplete['score']);
        $this->assertTrue($evalComplete['passes_safe_bulk_approval']);

        // Fact-backed summary includes only verified/recorded facts and omits unverified fees/hours
        $facts = app(FactBackedDescriptionService::class)->composeAttractionSummary($incomplete);
        $this->assertStringContainsString('Bhaktapur', (string) $facts);
        $this->assertStringNotContainsString('NPR', (string) $facts);
        $this->assertStringNotContainsString('Opening schedule', (string) $facts);
    }
}
