<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\OsmImportRun;
use App\Models\TravelPackage;
use App\Models\TrekkingRoute;
use App\Models\User;
use App\Services\TravelPackages\ImageReference;
use App\Services\TravelPackages\TravelPackageParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** The travel package import, run only against local synthetic pages. Stray requests fail the test. */
class TravelPackageImportTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://operator.test';

    private const PACKAGES = 5;

    /** @var array<string, mixed> Path (with query) => response body, or a prepared response. */
    private array $site = [];

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Storage::fake('local');
        Http::preventStrayRequests();
        config([
            'travel_packages.source.base_url' => self::BASE, 'travel_packages.source.name' => 'Fixture Operator', 'travel_packages.source.delay_ms' => 500,
            'travel_packages.image_hosts' => ['operator.test'],
            'trek_references.packages' => ['fixture-ridge-trek' => ['path' => '/treks/fixture-ridge-trek', 'linked_route' => 'test-ridge']],
        ]);
        foreach (['Fixture Gate' => [28.10, 84.10], 'Pine Camp' => [28.15, 84.12]] as $name => [$lat, $lng]) {
            Destination::create(['name' => $name, 'slug' => str($name)->slug(), 'destination_type' => 'village', 'country_code' => 'NP',
                'is_active' => true, 'latitude' => $lat, 'longitude' => $lng]);
        }
        $this->site = [
            '/robots.txt' => "User-agent: *\nAllow: /\nDisallow: /book/\nCrawl-delay: 2",
            '/treks' => $this->fixture('list-treks'), '/treks?page=2' => $this->fixture('list-treks-2'),
            '/expeditions' => $this->fixture('list-expeditions'), '/tours' => $this->fixture('list-tours'),
            '/activities/cultural-tours' => $this->fixture('list-cultural'),
            '/treks?activity=cultural-tours' => $this->fixture('list-cultural-treks'), '/tours?activity=cultural-tours' => $this->fixture('list-cultural-tours'),
        ];
        foreach (['/treks/fixture-ridge-trek' => 'Fixture Ridge Trek', '/treks/heritage-hill-trek' => 'Heritage Hill Trek',
            '/expeditions/fixture-peak' => 'Fixture Peak Expedition', '/tours/old-town-tour' => 'Old Town Tour'] as $path => $name) {
            $this->site[$path] = $this->detail($path, $name);
        }
        $this->site['/tours/lake-day-tour'] = $this->detail('/tours/lake-day-tour', 'Lake Day Tour', 'detail-sparse');
        Http::fake(function (Request $request) {
            $body = $this->site[substr($request->url(), strlen(self::BASE))] ?? null;

            return match (true) {
                $body === null => Http::response('Not found', 404),
                is_string($body) => Http::response($body, 200, ['Content-Type' => 'text/html; charset=utf-8']),
                default => $body,
            };
        });
    }

    private function fixture(string $name): string
    {
        return file_get_contents(base_path("tests/Fixtures/travel-packages/{$name}.html"));
    }

    private function detail(string $path, string $name, string $file = 'detail-full'): string
    {
        return str_replace(['{{URL}}', '{{NAME}}'], [self::BASE.$path, $name], $this->fixture($file));
    }

    private function import(array $options = [], int $exit = 0): void
    {
        $this->artisan('catalog:import-nepal-himalayan-hiker', $options)->assertExitCode($exit);
    }

    private function package(string $slug = 'fixture-ridge-trek'): TravelPackage
    {
        return TravelPackage::where('slug', $slug)->with(['days', 'images'])->sole();
    }

    private function requested(): array
    {
        return Http::recorded()->map(fn ($pair) => substr($pair[0]->url(), strlen(self::BASE)))->all();
    }

    private function savedReport(string $prefix): array
    {
        $file = collect(Storage::disk('local')->files('travel-package-imports'))->first(fn ($file) => str_starts_with(basename($file), $prefix));
        $this->assertNotNull($file, "A {$prefix} report is saved.");

        return json_decode(Storage::disk('local')->get($file), true);
    }

    private function reference(array $attributes = []): TrekkingRoute
    {
        $route = TrekkingRoute::create($attributes + ['name' => 'Old import', 'slug' => 'ref-fixture-ridge-trek', 'route_type' => 'trek', 'is_active' => false,
            'source_type' => 'web_reference', 'readiness_status' => 'imported', 'external_id' => 'fixture-ridge-trek', 'source_url' => self::BASE.'/treks/fixture-ridge-trek']);
        $route->stages()->create(['stage_order' => 1, 'day_number' => 1, 'travel_mode' => 'walk', 'from_name' => 'A', 'to_name' => 'B']);

        return $route;
    }

    // ---- Access -------------------------------------------------------------------------------------

    public function test_robots_rules_block_a_category_and_are_reported_without_requesting_it(): void
    {
        $this->site['/robots.txt'] = "User-agent: *\nDisallow: /expeditions\nCrawl-delay: 3";
        $this->import();

        $this->assertNotContains('/expeditions', $this->requested());
        $this->assertNotContains('/expeditions/fixture-peak', $this->requested());
        $run = OsmImportRun::sole();
        $this->assertSame('partial', $run->status);
        $this->assertSame('expeditions', $run->error_report['discovery']['blocked_listings'][0]['category']);
        $this->assertSame(1, $run->counters['blocked'], 'The expedition found on the treks list is reported, not fetched.');
        Sleep::assertSlept(fn ($duration) => (int) $duration->totalMilliseconds === 3000, count($this->requested()) - 1);
    }

    public function test_unreadable_robots_rules_stop_the_import(): void
    {
        $this->site['/robots.txt'] = Http::response('down', 503);
        $this->import(exit: 1);

        $this->assertSame(['/robots.txt'], $this->requested());
        $this->assertSame(0, TravelPackage::count());
    }

    public function test_requests_identify_the_importer_and_a_refusal_stops_the_run_without_retrying(): void
    {
        $this->site['/expeditions/fixture-peak'] = Http::response('Too many requests', 429);
        $this->import();

        Http::assertSent(fn (Request $request) => str_contains($request->header('User-Agent')[0], 'SmartTripPlanner-ReferenceImporter'));
        $requested = $this->requested();
        $this->assertSame(1, count(array_keys($requested, '/expeditions/fixture-peak')));
        $this->assertSame('/expeditions/fixture-peak', end($requested), 'Nothing is requested after the refusal.');
        $counters = OsmImportRun::sole()->counters;
        $this->assertSame([1, 1, 3], [$counters['created'], $counters['blocked'], $counters['skipped']]);
    }

    // ---- Discovery ----------------------------------------------------------------------------------

    public function test_discovery_follows_pagination_deduplicates_and_classifies(): void
    {
        $this->import(['--dry-run' => true]);
        $report = $this->savedReport('discovery-');

        $this->assertContains('treks '.self::BASE.'/treks?page=2', $report['listings_read']);
        $this->assertSame(self::PACKAGES, $report['unique_packages']);
        $this->assertSame(['treks' => 3, 'expeditions' => 1, 'tours' => 2, 'cultural-tours' => 2], array_map(fn ($row) => $row['discovered'], $report['categories']));
        $packages = collect($report['packages'])->keyBy('external_id');
        $this->assertFalse($packages->has('treks/menu-only-trek'), 'Menu links are not results.');
        $this->assertSame(['treks/fixture-ridge-trek' => 'trek', 'expeditions/fixture-peak' => 'expedition', 'treks/heritage-hill-trek' => 'trek',
            'tours/lake-day-tour' => 'tour', 'tours/old-town-tour' => 'cultural_tour'], $packages->map(fn ($row) => $row['type'])->all());
        $this->assertSame(['tours', 'cultural-tours'], $packages['tours/old-town-tour']['categories']);
        $this->assertSame(['treks', 'expeditions'], $packages['expeditions/fixture-peak']['categories']);
        $details = array_filter($this->requested(), fn ($path) => substr_count($path, '/') === 2 && $path !== '/activities/cultural-tours');
        $this->assertCount(self::PACKAGES, $details, 'Each detail page is requested once.');
        $this->assertCount(self::PACKAGES, array_unique($details));
    }

    public function test_dry_run_writes_no_database_rows(): void
    {
        $this->reference();
        $before = [TrekkingRoute::count(), OsmImportRun::count()];
        $this->import(['--dry-run' => true, '--replace-source' => true]);

        $this->assertSame(0, TravelPackage::count());
        $this->assertSame(0, DB::table('travel_package_days')->count());
        $this->assertSame($before, [TrekkingRoute::count(), OsmImportRun::count()]);
        $this->assertSame(1, $this->savedReport('import-')['replacement']['deleted'], 'The report says what would be replaced.');
    }

    public function test_category_limit_and_only_options_select_packages(): void
    {
        $this->import(['--category' => 'cultural-tours', '--limit' => '1']);
        $this->assertSame(['heritage-hill-trek'], TravelPackage::pluck('slug')->all());
        $this->import(['--only' => ['tours/lake-day-tour']]);
        $this->assertSame(2, TravelPackage::count());
        $this->import(['--only' => ['no-such-trek']], 2);
        $this->import(['--category' => 'cruises'], 2);
        $this->import(['--limit' => 'ten'], 2);
    }

    // ---- Parsing ------------------------------------------------------------------------------------

    public function test_details_are_parsed_from_structured_data_and_page_facts(): void
    {
        $this->import();
        $package = $this->package();

        $this->assertSame(['trek', 'Fixture Region', 3, 2, 'Technical', 'hard', 4100, 'FIX-3', 'Fixture Gate', 'High Hut'], [$package->package_type, $package->region,
            $package->duration_days, $package->duration_nights, $package->difficulty_label, $package->difficulty, $package->max_altitude_m, $package->trip_code, $package->start_name, $package->end_name]);
        $this->assertSame(['500.00', 'USD', 'per person', '2027-12-31'], [$package->published_price, $package->price_currency, $package->price_basis, $package->price_valid_until->toDateString()]);
        $this->assertSame([['Synthetic permit', 'Lodge nights'], ['Synthetic insurance']], [$package->inclusions, $package->exclusions]);
        $this->assertSame(self::BASE.'/treks/fixture-ridge-trek', $package->source_url);
        $this->assertStringContainsString('Fixture Operator', $package->attribution);
        $this->assertSame([], $package->missing_fields);
        $this->assertSame(['pending', false, 'created'], [$package->review_status, $package->is_published, $package->import_status]);
    }

    public function test_days_keep_source_order_and_unstated_values_stay_null(): void
    {
        $this->import();
        [$first, $rest, $last] = $this->package()->days->all();

        $this->assertSame([[1, 1], [2, 2], [3, 3]], $this->package()->days->map(fn ($day) => [$day->source_order, $day->day_number])->all());
        $this->assertSame('Drive to the gate, walk to Pine Camp', $first->title);
        $this->assertSame(['4-5 hrs', null, 8.0], [$first->duration_text, $first->duration_minutes, $first->distance_km], 'A range is kept as text, not averaged.');
        $this->assertSame(['Rest day', 'Breakfast', null, null, null], [$rest->activity, $rest->meals, $rest->accommodation, $rest->distance_km, $rest->duration_text]);
        $this->assertEqualsCanonicalizing(['distance_text', 'duration_text', 'elevation_gain_m', 'elevation_loss_m', 'accommodation'], $rest->missing_fields);
        $this->assertSame(['Pine Camp', 'High Hut', 'Pine Camp → Lost Meadow → High Hut', 300], [$last->from_name, $last->to_name, $last->route_text, $last->duration_minutes]);
        $this->assertSame(self::BASE.'/treks/fixture-ridge-trek#day-3', $last->source_url);
        $this->assertNull($last->to_latitude);
        $this->assertSame(['High Hut'], $last->unresolved_stops);
        $this->assertNull($first->unresolved_stops);
        $this->assertSame(1, $this->package()->unresolved_stop_count);
    }

    public function test_a_page_order_that_differs_from_the_day_numbers_is_preserved(): void
    {
        $html = str_replace(['day__no-num">2<', 'day__no-num">3<'], ['day__no-num">9<', 'day__no-num">2<'], $this->detail('/treks/x', 'X'));
        $data = app(TravelPackageParser::class)->parse($html, self::BASE.'/treks/x');

        $this->assertSame([1, 9, 2], array_column($data['days'], 'day'));
        $this->assertStringContainsString('page order was kept', implode(' ', $data['warnings']));
    }

    public function test_unreadable_values_are_left_out_and_lodging_is_read_without_a_meals_line(): void
    {
        $html = str_replace(['>5 hrs<', '<span class="day__fact">Meals: Breakfast</span>', '"numberOfItems":3'], ['>5-7perday(rotationov hrs<', '<span class="day__fact">Hotel by the pines</span>', '"numberOfItems":9'],
            $this->detail('/expeditions/x', 'X'));
        $data = app(TravelPackageParser::class)->parse($html, self::BASE.'/expeditions/x');

        $this->assertSame(['Rest day', null, 'Hotel by the pines'], [$data['days'][1]['activity'], $data['days'][1]['meals'], $data['days'][1]['accommodation']]);
        $this->assertSame(['Trek', null, null], [$data['days'][2]['activity'], $data['days'][2]['duration_text'], $data['days'][2]['duration_minutes']]);
        $this->assertStringContainsString('not readable', implode(' ', $data['warnings']));
        $this->assertStringContainsString('9 days in 3 itinerary entries', implode(' ', $data['warnings']));
    }

    public function test_a_sparse_page_stores_nulls_and_lists_what_is_missing(): void
    {
        $this->import();
        $package = $this->package('lake-day-tour');

        foreach (['description', 'region', 'duration_days', 'difficulty', 'max_altitude_m', 'published_price', 'price_currency', 'meals_summary', 'inclusions'] as $field) {
            $this->assertNull($package->{$field}, $field);
            $this->assertContains($field === 'difficulty' ? 'difficulty_label' : $field, $package->missing_fields);
        }
        $this->assertNull($package->days->sole()->from_name);
        $this->assertCount(0, $package->images);
    }

    // ---- Re-import ----------------------------------------------------------------------------------

    public function test_importing_again_changes_nothing_and_a_changed_page_updates_in_place(): void
    {
        $this->import();
        $dayIds = $this->package()->days->modelKeys();
        $this->import();
        $this->assertSame(self::PACKAGES, TravelPackage::count());
        $this->assertSame(self::PACKAGES, OsmImportRun::latest('id')->first()->counters['unchanged']);
        $this->assertSame($dayIds, $this->package()->days->modelKeys(), 'Unchanged packages are not rewritten.');

        $this->site['/treks/fixture-ridge-trek'] = str_replace('"500.00"', '"650.00"', $this->site['/treks/fixture-ridge-trek']);
        $this->import();
        $this->assertSame(['650.00', 'updated'], [$this->package()->published_price, $this->package()->import_status]);
        $this->assertCount(3, $this->package()->days);
        $this->assertSame(self::PACKAGES, TravelPackage::count());
        $this->assertSame(self::PACKAGES, TravelPackage::distinct()->count('source_url'));
    }

    public function test_reviewed_packages_and_administrator_corrections_survive_a_changed_page(): void
    {
        $this->import();
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $package = $this->package();
        $this->actingAs($admin)->put(route('admin.travel-packages.update', $package), ['name' => 'Corrected name', 'package_type' => 'trek'] + $package->only(['region', 'description', 'difficulty', 'duration_days']))->assertSessionHasNoErrors();
        $this->post(route('admin.travel-packages.review', $package), ['decision' => 'reviewed']);
        $this->site['/treks/fixture-ridge-trek'] = str_replace('"500.00"', '"650.00"', $this->site['/treks/fixture-ridge-trek']);
        $this->import(['--refresh' => true]);
        $this->assertSame(['source_changed', '500.00', 'reviewed'], [$this->package()->import_status, $this->package()->published_price, $this->package()->review_status]);

        $this->post(route('admin.travel-packages.review', $package), ['decision' => 'pending']);
        $this->import();
        $this->assertSame(['650.00', 'Corrected name'], [$this->package()->published_price, $this->package()->name]);
    }

    public function test_failed_pages_are_reported_and_do_not_stop_the_others(): void
    {
        $this->site['/tours/old-town-tour'] = Http::response('error', 500);
        $this->site['/treks/heritage-hill-trek'] = '<html><body><main><h1>No itinerary</h1></main></body></html>';
        $this->site['/tours/lake-day-tour'] = Http::response('', 301, ['Location' => 'https://elsewhere.test/']);
        $this->import();

        $run = OsmImportRun::sole();
        $this->assertSame(['partial', 2, 3], [$run->status, $run->counters['created'], $run->counters['failed']]);
        $reasons = collect($run->error_report['errors'])->pluck('reason', 'index');
        $this->assertStringContainsString('HTTP 500', $reasons['tours/old-town-tour']);
        $this->assertStringContainsString('no recognisable', $reasons['treks/heritage-hill-trek']);
        $this->assertStringContainsString('not followed', $reasons['tours/lake-day-tour']);
        $this->assertCount(3, $this->savedReport('import-')['results'] ? array_filter($this->savedReport('import-')['results'], fn ($row) => $row['status'] === 'failed') : []);
    }

    // ---- Replacing earlier rows ---------------------------------------------------------------------

    public function test_replace_source_removes_only_unused_rows_of_the_same_site_after_a_backup(): void
    {
        $curated = TrekkingRoute::create(['name' => 'Test Ridge', 'slug' => 'test-ridge', 'route_type' => 'trek', 'is_active' => true]);
        $curated->stages()->create(['stage_order' => 1, 'day_number' => 1, 'travel_mode' => 'walk', 'from_name' => 'A', 'to_name' => 'B']);
        $curatedFromSite = TrekkingRoute::create(['name' => 'Curated with link', 'slug' => 'curated-link', 'route_type' => 'trek', 'is_active' => true, 'source_url' => self::BASE.'/treks/heritage-hill-trek']);
        $elsewhere = $this->reference(['slug' => 'ref-other', 'source_url' => 'https://other.test/treks/fixture-ridge-trek?from=operator.test']);
        $notImported = $this->reference(['slug' => 'ref-gone', 'source_url' => self::BASE.'/treks/gone-trek']);
        $old = $this->reference(['linked_route_id' => $curated->id]);

        $this->import(['--replace-source' => true]);

        $this->assertNull($old->fresh());
        $this->assertSame(0, DB::table('trekking_stages')->where('trekking_route_id', $old->id)->count());
        foreach ([$curated, $curatedFromSite, $elsewhere, $notImported] as $kept) {
            $this->assertNotNull($kept->fresh(), $kept->slug.' is kept.');
        }
        $this->assertSame(1, $curated->stages()->count());
        $this->assertSame($curated->id, $this->package()->linked_route_id, 'The package takes over the link to the curated route.');
        $replacement = OsmImportRun::latest('id')->first()->error_report['replacement'];
        $this->assertSame([1, 1, 0, 1], [$replacement['deleted'], $replacement['stages_deleted'], $replacement['superseded'], $replacement['kept']]);
        $backup = json_decode(Storage::disk('local')->get($replacement['backup']), true);
        $this->assertContains('ref-fixture-ridge-trek', array_column($backup['trekking_routes'], 'slug'));
        $this->assertContains($old->id, array_column($backup['trekking_stages'], 'trekking_route_id'));
    }

    public function test_rows_used_by_a_trip_or_reviewed_by_an_administrator_are_superseded_not_deleted(): void
    {
        $used = $this->reference();
        $verified = $this->reference(['slug' => 'ref-heritage', 'source_url' => self::BASE.'/treks/heritage-hill-trek', 'readiness_status' => 'verified']);
        $user = User::factory()->create();
        $tripId = DB::table('trips')->insertGetId(['user_id' => $user->id, 'title' => 'My trek', 'trip_type' => 'trekking', 'trekking_route_id' => $used->id,
            'start_date' => '2027-01-01', 'end_date' => '2027-01-03', 'created_at' => now(), 'updated_at' => now()]);

        $this->import(['--replace-source' => true]);

        $this->assertSame(['superseded', 'superseded'], [$used->fresh()->import_status, $verified->fresh()->import_status]);
        $this->assertSame(1, $used->stages()->count());
        $this->assertSame($used->id, DB::table('trips')->where('id', $tripId)->value('trekking_route_id'));
        $this->assertSame(1, User::count());
    }

    public function test_the_older_reference_import_does_not_recreate_a_replaced_row(): void
    {
        $this->import(['--replace-source' => true]);
        config(['trek_references.source.base_url' => self::BASE]);
        $this->artisan('catalog:import-trek-references')->assertExitCode(0);

        $this->assertSame(0, TrekkingRoute::where('source_type', 'web_reference')->count());
    }

    // ---- Photos -------------------------------------------------------------------------------------

    public function test_photo_urls_are_validated_before_they_are_stored(): void
    {
        $this->assertSame(self::BASE.'/upload/a.webp', ImageReference::validUrl(self::BASE.'/upload/a.webp'));
        foreach (['http://operator.test/upload/a.webp', 'https://evil.test/upload/a.webp', 'https://operator.test@evil.test/upload/a.webp', 'https://operator.test:8443/upload/a.webp',
            'https://127.0.0.1/upload/a.webp', self::BASE.'/upload/../secret/a.webp', self::BASE.'/upload/a.svg', self::BASE.'/upload/a.php', self::BASE.'/other/a.webp',
            'javascript:alert(1)', 'file:///etc/a.webp', self::BASE.'/upload/a.webp" onerror="x', '', null] as $url) {
            $this->assertNull(ImageReference::validUrl($url), (string) $url);
        }
    }

    public function test_photo_credits_are_stored_and_no_photo_is_requested_or_saved(): void
    {
        $this->import();
        $images = $this->package()->images;

        $this->assertCount(3, $images, 'The insecure and foreign URLs are rejected.');
        $this->assertSame([self::BASE.'/upload/2026/01/ridge-1600.webp', self::BASE.'/upload/2026/01/ridge-800.webp', 'Asha Fixture', 'CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0/', true, true],
            [$images[0]->image_url, $images[0]->thumbnail_url, $images[0]->creator, $images[0]->license, $images[0]->license_url, $images[0]->local_storage_permitted, $images[0]->is_primary]);
        $this->assertSame([null, null, false], [$images[1]->creator, $images[1]->license, $images[1]->local_storage_permitted], 'No credit means no permission.');
        $this->assertSame(['Bina Fixture', 'CC BY-NC 2.0', false, 1], [$images[2]->creator, $images[2]->license, $images[2]->local_storage_permitted, $images[2]->day_number]);
        $this->assertSame(self::BASE.'/treks/fixture-ridge-trek', $images[0]->source_page_url);
        $this->assertSame([], array_filter($this->requested(), fn ($path) => str_contains($path, '/upload/')));
        $this->assertSame([], array_filter(Storage::disk('local')->allFiles(), fn ($file) => ! str_ends_with($file, '.json')));
    }

    public function test_no_images_leaves_photo_references_out_and_keeps_existing_ones(): void
    {
        $this->import(['--no-images' => true]);
        $this->assertSame(0, DB::table('travel_package_images')->count());
        $this->import();
        $count = DB::table('travel_package_images')->count();
        $this->assertGreaterThan(0, $count);
        $this->import(['--no-images' => true]);
        $this->assertSame($count, DB::table('travel_package_images')->count());
        $this->assertSame(self::PACKAGES, OsmImportRun::latest('id')->first()->counters['unchanged']);
    }
}
