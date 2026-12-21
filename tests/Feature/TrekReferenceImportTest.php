<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\OsmImportRun;
use App\Models\TrekkingRoute;
use App\Models\User;
use App\Services\Treks\RobotsPolicy;
use App\Services\Treks\TrekReferenceParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * Trek reference import from a local fixture page (never the live site): parsing, polite fetching,
 * de-duplication, protected administrator edits, run tracking, and review in Admin › Trekking Packages.
 */
class TrekReferenceImportTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = 'https://reference.test/treks/fixture-ridge-trek';

    private string $html;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Http::preventStrayRequests();
        $this->html = file_get_contents(base_path('tests/Fixtures/trek-reference/fixture-ridge-trek.html'));
        config([
            'trek_references.source.base_url' => 'https://reference.test',
            'trek_references.source.delay_ms' => 2000,
            'trek_references.packages' => ['fixture-ridge-trek' => ['path' => '/treks/fixture-ridge-trek', 'linked_route' => 'test-ridge']],
        ]);
        TrekkingRoute::create(['name' => 'Test Ridge (curated)', 'slug' => 'test-ridge', 'route_type' => 'trek', 'difficulty' => 'hard', 'is_active' => true]);
        foreach (['Fixture Gate' => [28.10, 84.10], 'Pine Camp' => [28.15, 84.12], 'High Hut' => [28.20, 84.15]] as $name => [$lat, $lng]) {
            Destination::create(['name' => $name, 'slug' => str($name)->slug(), 'destination_type' => 'village', 'country_code' => 'NP',
                'is_active' => true, 'latitude' => $lat, 'longitude' => $lng]);
        }
    }

    private function fakeSite(?string $html = null, string $robots = "User-agent: *\nAllow: /treks/\nDisallow: /*/print\nCrawl-delay: 1"): void
    {
        Http::fake([
            'reference.test/robots.txt' => Http::response($robots),
            'reference.test/treks/*' => Http::response($html ?? $this->html),
        ]);
    }

    private function import(array $options = []): \Illuminate\Testing\PendingCommand
    {
        return $this->artisan('catalog:import-trek-references', $options);
    }

    private function reference(): TrekkingRoute
    {
        return TrekkingRoute::where('source_type', 'web_reference')->with('stages')->sole();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        return $admin;
    }

    public function test_parser_reads_package_facts_and_ordered_days_without_inventing_values(): void
    {
        $data = app(TrekReferenceParser::class)->parse($this->html, self::PAGE);

        $this->assertSame('fixture-ridge-trek', $data['external_id']);
        $this->assertSame('Fixture Ridge Trek', $data['name']);
        $this->assertSame('Fixture Himal', $data['region']);
        $this->assertSame('hard', $data['difficulty']);
        $this->assertSame('Challenging', $data['difficulty_label'], 'Tooltip text is not part of the value.');
        $this->assertSame(4, $data['duration_days']);
        $this->assertSame(4100, $data['max_altitude_m']);
        $this->assertSame(500.0, $data['price']);
        $this->assertSame('USD', $data['currency']);
        $this->assertSame('Published per-person price, offer valid through 2027-12-31', $data['price_basis']);
        $this->assertSame('Teahouses on the trail', $data['accommodation']);
        $this->assertSame(['Synthetic trek permit', 'Lodge nights on the trail'], $data['inclusions']);
        $this->assertSame(['Synthetic travel insurance'], $data['exclusions']);
        $this->assertSame([1, 2, 3, 4], array_column($data['days'], 'day'));
        $this->assertSame(['walk', 'walk', 'rest', 'walk'], array_column($data['days'], 'mode'));
        $this->assertSame(['Fixture Gate', 'Pine Camp', 'High Hut', 'High Hut'], array_column($data['days'], 'from'));
        $this->assertSame(270, $data['days'][0]['walking_minutes'], '4-5 hrs is read as the midpoint.');
        $this->assertSame('Teahouse', $data['days'][0]['accommodation']);
        $this->assertSame('Lunch and dinner', $data['days'][0]['meals']);
        $this->assertNull($data['days'][3]['accommodation'], 'A day without a lodging fact stays unknown.');
        $this->assertSame('Fixture Gate', $data['start_name']);
        $this->assertSame('Lost Meadow', $data['end_name']);
        $this->assertSame(28.0, $data['total_distance_km']);
        $this->assertSame([], $data['warnings']);

        $empty = app(TrekReferenceParser::class)->parse('<html><body><h1>Only a title</h1></body></html>', self::PAGE);
        $this->assertNull($empty['price']);
        $this->assertNull($empty['currency']);
        $this->assertSame('unknown', $empty['difficulty']);
        $this->assertCount(2, $empty['warnings']);
    }

    public function test_robots_rules_use_the_longest_match_and_wildcards(): void
    {
        $robots = RobotsPolicy::parse("User-agent: *\nDisallow: /treks/\nAllow: /treks/fixture-*\nDisallow: /*/print$\nCrawl-delay: 3", 'SmartTripPlanner');

        $this->assertTrue($robots->allows('/treks/fixture-ridge-trek'));
        $this->assertFalse($robots->allows('/treks/other-trek'));
        $this->assertFalse($robots->allows('/guides/print'));
        $this->assertTrue($robots->allows('/guides/print/more'), 'A $ anchor only matches the end of the path.');
        $this->assertTrue($robots->allows('/treks/fixture-ridge-trek/print'), 'The longer Allow rule wins (RFC 9309).');
        $this->assertSame(3.0, (float) $robots->crawlDelay);
    }

    public function test_dry_run_fetches_politely_and_writes_nothing(): void
    {
        $this->fakeSite();

        $this->import(['--dry-run' => true])->expectsOutputToContain('Dry run: nothing was written.')->assertSuccessful();

        $this->assertDatabaseCount('osm_import_runs', 0);
        $this->assertSame(0, TrekkingRoute::where('source_type', 'web_reference')->count());
        $this->assertSame(['https://reference.test/robots.txt', self::PAGE], Http::recorded()->map(fn ($pair) => $pair[0]->url())->all());
        Http::assertSent(fn (Request $request) => str_starts_with($request->header('User-Agent')[0] ?? '', 'SmartTripPlanner-ReferenceImporter'));
    }

    public function test_import_stores_an_unpublished_reference_with_ordered_stages_and_a_run_record(): void
    {
        $this->fakeSite();

        $this->import()->assertSuccessful();

        $route = $this->reference();
        $this->assertSame('ref-fixture-ridge-trek', $route->slug);
        $this->assertFalse($route->is_active);
        $this->assertSame('imported', $route->readiness_status);
        $this->assertSame('created', $route->import_status);
        $this->assertSame(self::PAGE, $route->source_url);
        $this->assertSame('fixture-ridge-trek', $route->external_id);
        $this->assertSame('500.00', $route->published_price);
        $this->assertSame('USD', $route->price_currency);
        $this->assertSame('Breakfast, lunch and dinner during the trek', $route->meals_summary);
        $this->assertSame(TrekkingRoute::where('slug', 'test-ridge')->value('id'), $route->linked_route_id);
        $this->assertSame([1, 2, 3, 4], $route->stages->pluck('day_number')->all());
        $this->assertSame([1, 2, 3, 4], $route->stages->pluck('stage_order')->all());
        $this->assertSame(['walk', 'walk', 'rest', 'walk'], $route->stages->pluck('travel_mode')->all());
        $this->assertSame('Mountain lodge', $route->stages[1]->accommodation);
        $this->assertSame(28.15, (float) $route->stages[0]->to_latitude, 'Stops are placed from destinations with the same name.');
        $this->assertNull($route->stages[3]->to_latitude, 'An unknown stop is never given guessed coordinates.');
        $this->assertArrayHasKey('coordinates', $route->missingFields());

        $run = OsmImportRun::sole();
        $this->assertSame('succeeded', $run->status);
        $this->assertSame('trek_reference', $run->scope['source']);
        $this->assertSame(1, $run->counters['created']);
        $this->assertFalse((bool) $run->is_dry_run);
    }

    public function test_reimport_is_deduplicated_and_never_overwrites_confirmed_values(): void
    {
        $this->fakeSite();
        $this->import()->assertSuccessful();
        $route = $this->reference();
        $stageIds = $route->stages->pluck('id')->all();

        // Same page again: nothing changes, no duplicate.
        $this->import()->assertSuccessful();
        $this->assertSame(1, TrekkingRoute::where('source_type', 'web_reference')->count());
        $this->assertSame('unchanged', $route->fresh()->import_status);
        $this->assertSame($stageIds, $route->fresh()->stages()->pluck('id')->all());

        // An administrator corrects the price; the page then changes its price and description.
        $admin = $this->admin();
        $this->actingAs($admin)->put(route('admin.trekking-packages.update', $route), [
            'name' => $route->name, 'route_type' => 'trek', 'difficulty' => 'hard', 'region' => 'Fixture Himal', 'typical_days' => 4,
            'start_name' => 'Fixture Gate', 'end_name' => 'Lost Meadow', 'is_active' => 0, 'published_price' => '450', 'price_currency' => 'usd',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertContains('published_price', $route->fresh()->verified_fields);

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $this->fakeSite(str_replace(['"price":"500"', 'It climbs from'], ['"price":"650"', 'It now climbs from'], $this->html));
        $this->import()->assertSuccessful();
        $route->refresh();
        $this->assertSame('updated', $route->import_status);
        $this->assertSame('450.00', $route->published_price, 'Administrator edits are kept.');
        $this->assertSame('USD', $route->price_currency);
        $this->assertStringContainsString('It now climbs from', $route->description, 'Unconfirmed fields follow the source.');

        // After verification a changed page is flagged, and the reviewed day-wise stages are kept.
        $this->actingAs($admin)->post(route('admin.trekking-packages.verify', $route), ['decision' => 'verify'])->assertSessionHasNoErrors();
        $verifiedStages = $route->stages()->pluck('id')->all();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $this->fakeSite(str_replace('Trek to High Hut', 'Trek to the High Hut', $this->html));
        $this->import()->assertSuccessful();
        $route->refresh();
        $this->assertSame('source_changed', $route->import_status);
        $this->assertSame('verified', $route->readiness_status);
        $this->assertSame($verifiedStages, $route->stages()->pluck('id')->all());
        $this->assertSame('Trek to High Hut', $route->stages()->where('day_number', 2)->value('title'));
        $this->assertSame(1, TrekkingRoute::where('source_type', 'web_reference')->count());
    }

    public function test_robots_disallow_blocks_the_page_and_the_run_is_recorded_as_failed(): void
    {
        $this->fakeSite(robots: "User-agent: *\nDisallow: /treks/");

        $this->import()->assertFailed();

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/treks/'));
        $this->assertSame(0, TrekkingRoute::where('source_type', 'web_reference')->count());
        $run = OsmImportRun::sole();
        $this->assertSame('failed', $run->status);
        $this->assertSame('blocked: Disallowed by robots.txt; not fetched.', $run->error_report['errors'][0]['reason']);
    }

    public function test_requests_are_spaced_by_the_larger_of_crawl_delay_and_the_configured_delay(): void
    {
        config(['trek_references.packages' => [
            'fixture-ridge-trek' => ['path' => '/treks/fixture-ridge-trek', 'linked_route' => 'test-ridge'],
            'fixture-ridge-copy' => ['path' => '/treks/fixture-ridge-copy'],
        ]]);
        $this->fakeSite(robots: "User-agent: *\nCrawl-delay: 3");

        $this->import(['--dry-run' => true])->assertSuccessful();

        Sleep::assertSequence([Sleep::usleep(3_000_000)]);
    }

    public function test_unknown_package_keys_are_refused_before_any_request(): void
    {
        $this->import(['--only' => ['somewhere-else']])->expectsOutputToContain('Not a selected package')->assertExitCode(2);
        Http::assertNothingSent();
    }

    public function test_admin_reviews_verifies_and_publishes_imported_packages_in_the_existing_module(): void
    {
        $this->fakeSite();
        $this->import()->assertSuccessful();
        $route = $this->reference();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.trekking-packages.index', ['source' => 'web_reference', 'review' => 'unverified']))->assertOk()
            ->assertSee('Fixture Ridge Trek')->assertDontSee('Test Ridge (curated)');
        $this->actingAs($admin)->get(route('admin.trekking-packages.show', $route))->assertOk()
            ->assertSee(self::PAGE)->assertSee('USD 500.00')->assertSee('Stop not placed')->assertSee('data-missing-fields', false)
            ->assertSee('Stop coordinates for day 4')->assertSee('Mountain lodge');

        $this->actingAs(User::factory()->create())->post(route('admin.trekking-packages.publish', $route), ['published' => 1])->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('admin.trekking-packages.verify', $route), ['decision' => 'verify'])->assertForbidden();

        // Unverified imports and unplaced stops cannot be published.
        $this->actingAs($admin)->post(route('admin.trekking-packages.publish', $route), ['published' => 1])->assertSessionHasErrors('publish');
        $this->actingAs($admin)->post(route('admin.trekking-packages.verify', $route), ['decision' => 'verify'])->assertSessionHasNoErrors();
        $this->assertTrue($route->fresh()->isVerified());
        $this->assertSame($admin->id, $route->fresh()->verified_by_user_id);
        $this->actingAs($admin)->post(route('admin.trekking-packages.publish', $route), ['published' => 1])->assertSessionHasErrors('publish');
        $this->assertFalse($route->fresh()->is_active);

        // Safe update: return to review, add the missing place, re-import, verify, publish.
        $this->actingAs($admin)->post(route('admin.trekking-packages.verify', $route), ['decision' => 'unverify'])->assertSessionHasNoErrors();
        Destination::create(['name' => 'Lost Meadow', 'slug' => 'lost-meadow', 'destination_type' => 'village', 'country_code' => 'NP',
            'is_active' => true, 'latitude' => 28.12, 'longitude' => 84.11]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $this->fakeSite(str_replace('Lost Meadow</span>', 'Lost Meadow </span>', $this->html).' ');
        $route->forceFill(['source_hash' => null])->save();
        $this->import()->assertSuccessful();
        $this->assertArrayNotHasKey('coordinates', $route->fresh()->missingFields());
        $this->actingAs($admin)->post(route('admin.trekking-packages.verify', $route), ['decision' => 'verify']);
        $this->actingAs($admin)->post(route('admin.trekking-packages.publish', $route), ['published' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($route->fresh()->is_active);
        $this->assertDatabaseHas('admin_activity_logs', ['admin_user_id' => $admin->id, 'action' => 'trekking.package.published', 'entity_id' => $route->id]);

        // Returning a published import to review takes it off the public pages.
        $this->actingAs($admin)->post(route('admin.trekking-packages.verify', $route), ['decision' => 'unverify']);
        $this->assertFalse($route->fresh()->is_active);
    }
}
