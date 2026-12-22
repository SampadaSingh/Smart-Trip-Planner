<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\TrekkingRoute;
use App\Models\Trip;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public static function adminPages(): array
    {
        return [
            'dashboard' => ['admin.dashboard', '/admin/dashboard', 'Dashboard'],
            'users' => ['admin.users.index', '/admin/users', 'Users'],
            'destinations' => ['admin.destinations.index', '/admin/destinations', 'Destinations'],
            'places' => ['admin.places.index', '/admin/places', 'Places & Attractions'],
            'trekking' => ['admin.trekking-packages.index', '/admin/trekking-packages', 'Trekking Packages'],
            'travel packages' => ['admin.travel-packages.index', '/admin/travel-packages', 'Travel Packages'],
            'transport' => ['admin.transport-pricing.index', '/admin/transport-pricing', 'Transport & Pricing'],
            'data' => ['admin.data-management.index', '/admin/data-management', 'Data Management'],
            'system' => ['admin.system-monitoring.index', '/admin/system-monitoring', 'System Monitoring'],
            'reports' => ['admin.reports.index', '/admin/reports', 'Reports & Analytics'],
            'settings' => ['admin.settings.index', '/admin/settings', 'Settings'],
        ];
    }

    #[DataProvider('adminPages')]
    public function test_admin_pages_use_named_routes_and_require_an_active_administrator(string $name, string $path, string $label): void
    {
        $this->assertSame(url($path), route($name));

        $this->get(route($name))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route($name))->assertForbidden();

        $inactiveAdmin = $this->admin();
        $inactiveAdmin->forceFill(['is_active' => false])->save();
        $this->actingAs($inactiveAdmin)->get(route($name))->assertForbidden();

        $response = $this->actingAs($this->admin())->get(route($name))->assertOk();

        $active = $this->dom($response->getContent())->query('//nav[@aria-label="Administrator navigation"]//a[@aria-current="page"]');
        $this->assertSame(1, $active->length, "Exactly one sidebar link should be current on {$path}.");
        $this->assertSame($label, trim($active->item(0)->textContent));
    }

    public function test_sidebar_lists_the_required_sections_once_with_accessible_mobile_controls(): void
    {
        $response = $this->actingAs($this->admin(['name' => 'Asha Admin']))->get(route('admin.dashboard'))->assertOk();
        $dom = $this->dom($response->getContent());

        $this->assertSame(0, $dom->query('//nav[@aria-label="Administrator navigation"]//p')->length, 'The sidebar has no section heading text.');
        $this->assertSame(5, $dom->query('//nav[@aria-label="Administrator navigation"]/ul')->length);

        $links = collect(iterator_to_array($dom->query('//nav[@aria-label="Administrator navigation"]//a')))
            ->map(fn ($node) => trim($node->textContent))->all();
        $this->assertSame([
            'Dashboard', 'Users', 'Destinations', 'Places & Attractions', 'Trekking Packages', 'Travel Packages', 'Transport & Pricing',
            'Data Management', 'System Monitoring', 'Reports & Analytics', 'Settings',
        ], $links);

        $this->assertSame(1, $dom->query('//aside[@id="adminSidebar"]')->length);
        $this->assertSame(1, $dom->query('//button[@aria-controls="adminSidebar"][@aria-expanded="false"][@data-menu-toggle]')->length);
        $this->assertSame(1, $dom->query('//main[@id="main-content"][@tabindex="-1"]')->length);
        $this->assertSame(1, $dom->query('//form[@action="'.route('logout').'"]//input[@name="_token"]')->length);
        $response->assertSee('Asha Admin')->assertSee('Smart Trip Planner');
    }

    public function test_legacy_geographic_tools_highlight_their_new_sidebar_section(): void
    {
        $admin = $this->admin();

        foreach ([
            [route('admin.geographic.index'), 'Data Management'],
            [route('admin.geographic.quality.index'), 'Data Management'],
            [route('admin.geographic.reviews.index'), 'Places & Attractions'],
            [route('admin.geographic.duplicates.index'), 'Places & Attractions'],
            [route('admin.geographic.references.index', 'transport-modes'), 'Transport & Pricing'],
            [route('admin.geographic.references.index', 'categories'), 'Settings'],
        ] as [$url, $label]) {
            $active = $this->dom($this->actingAs($admin)->get($url)->assertOk()->getContent())
                ->query('//nav[@aria-label="Administrator navigation"]//a[@aria-current="page"]');
            $this->assertSame(1, $active->length, $url);
            $this->assertSame($label, trim($active->item(0)->textContent), $url);
        }
    }

    public function test_dashboard_metrics_and_recent_records_come_from_the_database(): void
    {
        $admin = $this->admin();
        $traveler = User::factory()->create(['name' => 'Recent Traveler']);
        User::factory()->create()->forceFill(['is_active' => false])->save();
        Trip::create(['user_id' => $traveler->id, 'title' => 'Bhaktapur heritage day', 'trip_type' => 'city', 'start_date' => '2027-01-10', 'end_date' => '2027-01-10']);
        Trip::create(['user_id' => $traveler->id, 'title' => 'Deleted trip', 'trip_type' => 'city', 'start_date' => '2027-02-01', 'end_date' => '2027-02-02'])->delete();
        Destination::create(['name' => 'Kathmandu', 'slug' => 'kathmandu', 'destination_type' => 'city', 'country_code' => 'NP', 'is_active' => true]);
        TrekkingRoute::create(['name' => 'Poon Hill', 'slug' => 'poon-hill', 'route_type' => 'trek', 'is_active' => true]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $dom = $this->dom($response->getContent());
        $metric = fn (string $key) => trim($dom->query('//*[@data-metric="'.$key.'"]/strong')->item(0)->textContent);

        $this->assertSame(5, $dom->query('//section[@aria-label="Platform totals"]/*[@data-metric]')->length, 'The dashboard shows exactly five statistic cards.');
        $this->assertSame('3', $metric('total-users'));
        $this->assertSame('1', $metric('destinations'));
        $this->assertSame('0', $metric('attractions'));
        $this->assertSame('1', $metric('trekking-packages'));
        $response->assertSee('Welcome back, Administrator!')
            ->assertSee('Recent Traveler')->assertSee('Bhaktapur heritage day')->assertDontSee('Deleted trip')
            ->assertSee('Manage Transport')->assertSee('Read/write OK');
    }

    public function test_user_list_paginates_and_filters_without_exposing_secrets(): void
    {
        $admin = $this->admin();
        User::factory()->count(22)->create();
        $match = User::factory()->create(['name' => 'Findable Person', 'email' => 'findable@example.test']);
        $match->forceFill(['remember_token' => 'remember-token-secret-value'])->save();

        $firstPage = $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();
        $this->assertSame(20, $this->dom($firstPage->getContent())->query('//tr[@data-user-row]')->length);
        $this->actingAs($admin)->get(route('admin.users.index', ['page' => 2]))->assertOk()
            ->assertSee('data-user-row', false);

        $filtered = $this->actingAs($admin)->get(route('admin.users.index', ['q' => 'findable']))->assertOk();
        $this->assertSame(1, $this->dom($filtered->getContent())->query('//tr[@data-user-row]')->length);
        $filtered->assertSee('findable@example.test');

        $this->actingAs($admin)->get(route('admin.users.index', ['role' => 'admin']))->assertOk()
            ->assertSee($admin->email)->assertDontSee('findable@example.test');
        $this->actingAs($admin)->get(route('admin.users.index', ['role' => 'owner']))->assertSessionHasErrors('role');

        $details = $this->actingAs($admin)->get(route('admin.users.show', $match->id))->assertOk()
            ->assertSee('Findable Person');
        $hash = $match->fresh()->getAuthPassword();
        foreach ([$firstPage, $filtered, $details] as $page) {
            $page->assertDontSee($hash, false)->assertDontSee('remember-token-secret-value', false);
        }
    }

    public function test_state_changing_admin_actions_need_post_csrf_and_an_administrator(): void
    {
        $traveler = User::factory()->create();
        $this->actingAs($traveler)->post(route('admin.geographic.quality.run'))->assertForbidden();
        $this->actingAs($traveler)->post(route('admin.geographic.duplicates.scan'))->assertForbidden();
        $this->assertDatabaseCount('admin_activity_logs', 0);

        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/geographic/quality/run')->assertMethodNotAllowed();

        $dom = $this->dom($this->actingAs($admin)->get(route('admin.data-management.index'))->assertOk()->getContent());
        foreach ([route('admin.geographic.quality.run'), route('admin.geographic.duplicates.scan')] as $action) {
            $form = $dom->query('//form[@method="POST"][@action="'.$action.'"][@data-confirm]');
            $this->assertSame(1, $form->length, $action);
            $this->assertSame(1, $dom->query('.//input[@name="_token"]', $form->item(0))->length);
        }

        $this->actingAs($admin)->post(route('admin.geographic.duplicates.scan'))->assertRedirect();
        $this->assertDatabaseHas('admin_activity_logs', ['admin_user_id' => $admin->id, 'action' => 'geographic.duplicates.scanned']);
    }

    public function test_settings_and_monitoring_pages_never_render_secrets(): void
    {
        config([
            'database.connections.sqlite.password' => 'db-password-should-not-render',
            'geographic.tiles.api_key' => 'maptiler-key-should-not-render',
            'mail.mailers.smtp.password' => 'mail-password-should-not-render',
            'geographic.providers.osrm.url' => 'https://user:url-secret-should-not-render@osrm.example.test/route',
        ]);
        DB::table('failed_jobs')->insert([
            'uuid' => 'job-uuid', 'connection' => 'database', 'queue' => 'imports', 'payload' => '{"token":"payload-secret-should-not-render"}',
            'exception' => "RuntimeException: exception-detail-should-not-render\n#0 trace", 'failed_at' => now(),
        ]);
        $admin = $this->admin();

        foreach (['admin.settings.index', 'admin.system-monitoring.index', 'admin.dashboard'] as $route) {
            $response = $this->actingAs($admin)->get(route($route))->assertOk();
            $response->assertDontSee(config('app.key'), false);
            foreach (['db-password', 'maptiler-key', 'mail-password', 'url-secret', 'payload-secret', 'exception-detail'] as $secret) {
                $response->assertDontSee($secret, false);
            }
        }

        $this->actingAs($admin)->get(route('admin.system-monitoring.index'))
            ->assertSee('RuntimeException')->assertSee('osrm.example.test')->assertSee('Connected');
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertSee('Configured (hidden)');
    }

    public function test_reports_use_real_aggregates_and_show_empty_states(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.reports.index'))->assertOk()
            ->assertSee('No trips have been created yet.')
            ->assertSee('No trips have destinations selected yet.');

        $traveler = User::factory()->create();
        $pokhara = Destination::create(['name' => 'Pokhara', 'slug' => 'pokhara', 'destination_type' => 'city', 'country_code' => 'NP', 'is_active' => true]);
        foreach (['city', 'city', 'hiking'] as $index => $type) {
            $trip = Trip::create(['user_id' => $traveler->id, 'title' => "Trip {$index}", 'trip_type' => $type, 'start_date' => '2027-03-01', 'end_date' => '2027-03-02']);
            $trip->destinations()->attach($pokhara->id, ['sequence' => 1]);
        }

        $response = $this->actingAs($admin)->get(route('admin.reports.index'))->assertOk();
        $dom = $this->dom($response->getContent());
        $rows = fn (string $report) => collect(iterator_to_array($dom->query('//*[@data-report="'.$report.'"]//tbody/tr')))
            ->map(fn ($row) => collect(iterator_to_array($row->getElementsByTagName('td')))->map(fn ($cell) => trim($cell->textContent))->filter()->implode(' '))->all();

        $this->assertSame(['City 2', 'Hiking 1'], $rows('trips-type'));
        $this->assertSame(['Draft 3'], $rows('trips-status'));
        $this->assertSame(['Pokhara 3'], $rows('popular-destinations'));
        $response->assertSee('No trips have transport modes selected yet.');
    }

    public function test_trekking_package_details_show_stages_for_unpublished_routes(): void
    {
        $route = TrekkingRoute::create(['name' => 'Draft Valley Trek', 'slug' => 'draft-valley', 'route_type' => 'trek', 'difficulty' => 'moderate', 'region' => 'Gandaki', 'start_name' => 'Nayapul', 'end_name' => 'Ghorepani', 'is_active' => false]);
        $route->stages()->create(['stage_order' => 1, 'day_number' => 1, 'travel_mode' => 'walk', 'from_name' => 'Nayapul', 'to_name' => 'Tikhedhunga', 'distance_km' => 9.5]);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.trekking-packages.index', ['status' => 'draft']))->assertOk()
            ->assertSee('Draft Valley Trek')->assertSee('Nayapul');
        $this->actingAs($admin)->get(route('admin.trekking-packages.show', $route))->assertOk()
            ->assertSee('Tikhedhunga')->assertSee('No trail line')->assertDontSee('View trail map');
    }

    public function test_traveler_routes_remain_accessible_and_keep_the_traveler_navigation(): void
    {
        $traveler = User::factory()->create();

        foreach (['traveler.dashboard', 'traveler.trips.index', 'traveler.trips.create', 'traveler.saved-places.index', 'traveler.expenses.index', 'traveler.profile', 'account.password.edit', 'geographic.explore', 'treks.index'] as $route) {
            $response = $this->actingAs($traveler)->get(route($route));
            $response->assertOk();
            $response->assertDontSee('Administrator navigation');
        }

        $this->actingAs($traveler)->get(route('traveler.dashboard'))->assertSee('Traveler navigation');
    }

    public function test_admin_account_security_page_uses_the_admin_sidebar(): void
    {
        $response = $this->actingAs($this->admin())->get(route('account.password.edit'))->assertOk();
        $dom = $this->dom($response->getContent());

        $this->assertSame(0, $dom->query('//nav[@aria-label="Administrator navigation"]//a[@aria-current="page"]')->length);
        $active = $dom->query('//nav[@aria-label="Administrator account"]//a[@aria-current="page"]');
        $this->assertSame(1, $active->length);
        $this->assertSame('Account security', trim($active->item(0)->textContent));
    }

    private function admin(array $attributes = []): User
    {
        $admin = User::factory()->create($attributes);
        $admin->forceFill(['role' => 'admin'])->save();

        return $admin;
    }

    private function dom(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        return new DOMXPath($document);
    }
}
