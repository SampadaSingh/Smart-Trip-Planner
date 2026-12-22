<?php

namespace Tests\Feature;

use App\Models\AdminActivityLog;
use App\Models\OsmImportRun;
use App\Models\TravelPackage;
use App\Models\TrekkingRoute;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Review and publishing in the admin workspace, and what travellers can see. */
class TravelPackagePagesTest extends TestCase
{
    use RefreshDatabase;

    private function package(array $attributes = [], bool $days = true): TravelPackage
    {
        $slug = $attributes['slug'] ?? 'fixture-ridge';
        $url = 'https://operator.test/treks/'.$slug;
        $package = TravelPackage::create($attributes + ['name' => 'Fixture Ridge', 'slug' => $slug, 'package_type' => 'trek', 'source_categories' => ['treks', 'cultural-tours'],
            'source_key' => 'nepalhimalayanhiker', 'source_name' => 'Fixture Operator', 'source_url' => $url, 'source_url_hash' => hash('sha256', $url), 'external_id' => 'treks/'.$slug,
            'region' => 'Fixture Region', 'duration_days' => 2, 'difficulty' => 'hard', 'difficulty_label' => 'Technical', 'published_price' => 500, 'price_currency' => 'USD', 'price_basis' => 'per person',
            'accommodation_summary' => 'Lodges', 'inclusions' => ['Synthetic permit'], 'exclusions' => ['Synthetic insurance'],
            'import_status' => 'created', 'source_hash' => str_repeat('a', 64), 'imported_at' => now(), 'attribution' => 'Itinerary published by Fixture Operator.']);
        if ($days) {
            foreach ([['Walk to Pine Camp', 'Gate → Pine Camp', 'Pine Camp'], ['Walk to High Hut', 'Pine Camp → High Hut', 'High Hut']] as $index => [$title, $route, $to]) {
                $package->days()->create(['source_order' => $index + 1, 'day_number' => $index + 1, 'title' => $title, 'route_text' => $route, 'to_name' => $to, 'meals' => 'Breakfast',
                    'accommodation' => 'Stone hut', 'unresolved_stops' => $index ? ['High Hut'] : null, 'missing_fields' => ['distance_text', 'elevation_gain_m'], 'source_url' => $url.'#day-'.($index + 1)]);
            }
        }
        $package->images()->create(['source_order' => 1, 'image_url' => 'https://operator.test/upload/ridge.webp', 'image_url_hash' => hash('sha256', 'ridge'), 'source_page_url' => $url,
            'caption' => 'The ridge', 'alt_text' => 'A ridge', 'creator' => 'Asha Fixture', 'license' => 'CC BY-SA 4.0', 'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/',
            'provider' => 'Fixture Operator', 'is_primary' => true, 'local_storage_permitted' => true]);

        return $package;
    }

    private function publish(TravelPackage $package): TravelPackage
    {
        $package->forceFill(['review_status' => 'reviewed', 'reviewed_at' => now(), 'is_published' => true])->save();

        return $package;
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        return $admin;
    }

    public function test_admin_pages_require_an_administrator(): void
    {
        $package = $this->package();
        foreach ([route('admin.travel-packages.index'), route('admin.travel-packages.imports'), route('admin.travel-packages.show', $package)] as $url) {
            auth()->logout();
            $this->get($url)->assertRedirect(route('login'));
            $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        }
        $this->post(route('admin.travel-packages.publish', $package), ['published' => 1])->assertForbidden();
    }

    public function test_admin_can_filter_and_search_packages(): void
    {
        $this->package();
        $this->package(['slug' => 'old-town', 'name' => 'Old Town Walk', 'package_type' => 'cultural_tour', 'import_status' => 'source_changed', 'review_status' => 'reviewed']);
        $this->actingAs($this->admin());
        foreach ([['type' => 'cultural_tour'], ['import' => 'source_changed'], ['review' => 'reviewed'], ['q' => 'town']] as $filter) {
            $this->get(route('admin.travel-packages.index', $filter))->assertOk()->assertSee('Old Town Walk')->assertDontSee('Fixture Ridge');
        }
        $this->get(route('admin.travel-packages.index', ['source' => 'nepalhimalayanhiker']))->assertSee('Old Town Walk')->assertSee('Fixture Ridge');
        $this->get(route('admin.travel-packages.index', ['source' => 'nobody']))->assertSee('No imported packages match');
        $this->get(route('admin.travel-packages.index', ['type' => 'cruise']))->assertSessionHasErrors('type');
    }

    public function test_admin_review_shows_source_credits_days_gaps_and_unplaced_stops(): void
    {
        $package = $this->package();
        $this->actingAs($this->admin())->get(route('admin.travel-packages.show', $package))->assertOk()
            ->assertSee('Itinerary published by Fixture Operator.')->assertSee($package->source_url)
            ->assertSee('Asha Fixture')->assertSee('CC BY-SA 4.0')->assertSee('https://creativecommons.org/licenses/by-sa/4.0/')->assertSee('https://operator.test/upload/ridge.webp')
            ->assertSeeInOrder(['Day 1', 'Walk to Pine Camp', 'Day 2', 'Walk to High Hut'])
            ->assertSee('Best season')->assertSee('Day 2: High Hut')->assertSee('Needs review');
    }

    public function test_only_reviewed_packages_can_be_published_and_returning_one_unpublishes_it(): void
    {
        $package = $this->package();
        $this->actingAs($this->admin());
        $this->post(route('admin.travel-packages.publish', $package), ['published' => 1])->assertSessionHasErrors('publish');
        $this->assertFalse($package->fresh()->is_published);

        $this->post(route('admin.travel-packages.review', $package), ['decision' => 'reviewed'])->assertSessionHasNoErrors();
        $this->post(route('admin.travel-packages.publish', $package), ['published' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($package->fresh()->is_published);

        $this->post(route('admin.travel-packages.review', $package), ['decision' => 'pending']);
        $this->assertSame([false, 'pending', null], [$package->fresh()->is_published, $package->fresh()->review_status, $package->fresh()->reviewed_at]);
        $this->assertSame(3, AdminActivityLog::where('entity_type', TravelPackage::class)->count());

        $empty = $this->package(['slug' => 'empty'], days: false);
        $this->post(route('admin.travel-packages.review', $empty), ['decision' => 'reviewed'])->assertSessionHasErrors('review');
    }

    public function test_bulk_publish_command_publishes_every_package_with_an_itinerary_and_logs_it(): void
    {
        $package = $this->package();
        $empty = $this->package(['slug' => 'empty'], days: false);
        $this->artisan('catalog:publish-packages')->assertExitCode(2);
        $this->admin();

        $this->artisan('catalog:publish-packages --dry-run')->assertSuccessful();
        $this->assertFalse($package->fresh()->is_published);

        $this->artisan('catalog:publish-packages')->assertSuccessful();
        $this->get(route('packages.show', $package))->assertOk();
        $this->assertNull($package->fresh()->reviewed_by_user_id);
        $this->assertFalse($empty->fresh()->is_published);
        $this->assertSame(1, AdminActivityLog::where('action', 'travel.package.bulk_published')->count());
        $this->artisan('catalog:publish-packages')->assertSuccessful();
        $this->assertSame(1, AdminActivityLog::count());
    }

    public function test_admin_sees_import_history_and_errors(): void
    {
        OsmImportRun::create(['operation' => 'import', 'source_provider' => config('travel_packages.source.key'), 'scope' => [], 'fingerprint' => str_repeat('b', 64), 'status' => 'partial',
            'started_at' => now(), 'counters' => ['created' => 4, 'failed' => 1], 'error_report' => ['errors' => [['index' => 'tours/x', 'name' => 'https://operator.test/tours/x', 'reason' => 'failed: HTTP 500.']],
                'discovery' => ['unique_packages' => 5, 'categories' => ['tours' => ['discovered' => 5, 'declared' => 5]]]]]);
        $this->actingAs($this->admin())->get(route('admin.travel-packages.imports'))->assertOk()
            ->assertSee('Partial')->assertSee('5 unique')->assertSee('Created: 4')->assertSee('https://operator.test/tours/x')->assertSee('HTTP 500');
    }

    public function test_travellers_see_only_reviewed_and_published_packages(): void
    {
        $draft = $this->package(['slug' => 'draft', 'name' => 'Draft Package']);
        $unreviewed = $this->package(['slug' => 'unreviewed', 'name' => 'Unreviewed Package', 'is_published' => true]);
        $public = $this->publish($this->package());

        $this->get(route('packages.index'))->assertOk()->assertSee('Fixture Ridge')->assertDontSee('Draft Package')->assertDontSee('Unreviewed Package')
            ->assertDontSee('Fixture Operator')->assertDontSee('Updated '.now()->format('j M Y'))->assertDontSee('https://operator.test/treks', false);
        $this->get(route('packages.index', ['type' => 'tour']))->assertOk()->assertDontSee('Fixture Ridge');
        foreach ([$draft, $unreviewed] as $hidden) {
            $this->get(route('packages.show', $hidden))->assertNotFound();
            $this->actingAs($this->admin())->get(route('packages.show', $hidden))->assertNotFound();
        }
        $this->actingAs(User::factory()->create())->get(route('packages.show', $public))->assertOk();
    }

    public function test_package_page_shows_no_source_or_update_date_and_claims_no_verification(): void
    {
        $package = $this->publish($this->package());
        $response = $this->get(route('packages.show', $package))->assertOk()
            ->assertSee('Technical')->assertSee('USD 500')->assertSee('per person')->assertSee('Lodges')->assertSee('Synthetic permit')->assertSee('Synthetic insurance')
            ->assertSeeInOrder(['Day 1', 'Gate → Pine Camp', 'Day 2', 'Pine Camp → High Hut'])
            ->assertSee('Asha Fixture')->assertSee('CC BY-SA 4.0')->assertDontSee('Source: ')->assertDontSee('Updated '.now()->format('j M Y'))->assertDontSee($package->source_url)
            ->assertSee('Not listed: distance.');
        $this->assertStringNotContainsString('>Verified<', $response->getContent());
        $response->assertDontSee('data-grouped-days', false);
        $package->update(['duration_days' => 30]);
        $this->get(route('packages.show', $package))->assertSee('30-day package is described in 2 entries');
    }

    public function test_package_cards_show_image_name_description_and_price_only(): void
    {
        $this->publish($this->package(['description' => 'A quiet synthetic ridge walk.']));
        $this->publish($this->package(['slug' => 'unpriced', 'name' => 'Unpriced Ridge', 'published_price' => null, 'price_currency' => null]));

        $this->get(route('packages.index', ['view' => 'all']))->assertOk()
            ->assertSee('https://operator.test/upload/ridge.webp')->assertSee('alt="A ridge"', false)->assertSee('loading="lazy"', false)
            ->assertSee('Fixture Ridge')->assertSee('A quiet synthetic ridge walk.')->assertSee('USD 500')->assertSee('Price not listed')
            ->assertSee('View package')->assertSee('package-grid', false)
            ->assertDontSee('Asha Fixture')->assertDontSee('Fixture Operator')->assertDontSee('package-reason', false);
    }

    public function test_a_published_package_supplements_its_curated_route_without_becoming_a_trek_route(): void
    {
        $route = TrekkingRoute::create(['name' => 'Curated Ridge', 'slug' => 'curated-ridge', 'route_type' => 'trek', 'difficulty' => 'hard', 'is_active' => true]);
        $route->stages()->create(['stage_order' => 1, 'day_number' => 1, 'travel_mode' => 'walk', 'from_name' => 'Gate', 'to_name' => 'Pine Camp',
            'from_latitude' => 28.1, 'from_longitude' => 84.1, 'to_latitude' => 28.2, 'to_longitude' => 84.2]);
        $package = $this->package(['linked_route_id' => $route->id]);

        $this->get(route('treks.index'))->assertOk()->assertDontSee('USD 500');
        $this->publish($package);
        $this->get(route('treks.index'))->assertOk()->assertSee('USD 500')->assertDontSee('Fixture Ridge');
        $this->get(route('treks.show', $route))->assertOk()->assertSee(route('packages.show', $package));
        $this->get(route('packages.show', $package))->assertSee(route('treks.show', $route));
        $this->assertSame(1, TrekkingRoute::count());
    }
}
