<?php

namespace Tests\Feature;

use App\Models\TravelPackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalPricingTest extends TestCase
{
    use RefreshDatabase;

    private function package(string $slug = 'valley-walk', string $name = 'Valley Walk (synthetic)'): TravelPackage
    {
        return TravelPackage::forceCreate(['name' => $name, 'slug' => $slug, 'external_id' => $slug, 'import_status' => 'created', 'source_hash' => hash('sha256', $slug), 'imported_at' => now(), 'attribution' => 'Synthetic.', 'package_type' => 'tour', 'duration_days' => 3,
            'published_price' => 100, 'price_currency' => 'USD', 'is_published' => true, 'review_status' => 'reviewed',
            'source_key' => 'fixture', 'source_name' => 'Fixture', 'source_url' => 'https://example.test/'.$slug, 'source_url_hash' => hash('sha256', $slug)]);
    }

    public function test_each_visitor_sees_their_own_rate(): void
    {
        $package = $this->package();

        // A guest has no nationality, so sees neither rate and cannot ask for one.
        $this->get(route('packages.show', ['package' => $package, 'visitor' => 'nepali']))->assertSee('to see the price for your nationality')->assertDontSee('USD 100')->assertDontSee('NPR 7,500')->assertDontSee('Rates for');

        $foreigner = User::factory()->create(['nationality' => 'foreigner']);
        $this->actingAs($foreigner)->get(route('packages.show', ['package' => $package, 'visitor' => 'nepali']))->assertSee('USD 100')->assertDontSee('NPR 7,500');

        $nepali = User::factory()->create(['nationality' => 'nepali']);
        $this->actingAs($nepali)->get(route('packages.show', ['package' => $package, 'visitor' => 'foreigner']))->assertSee('Local estimate')->assertSee('NPR 7,500 – 9,000')->assertDontSee('USD 100');
    }

    public function test_an_entered_price_replaces_the_estimate_and_drives_the_budget(): void
    {
        $package = $this->package();
        $package->localPrice()->create(['min_npr' => 6000, 'source_name' => 'Fixture Desk', 'checked_on' => today()]);
        $nepali = User::factory()->create(['nationality' => 'nepali']);

        $this->actingAs($nepali)->get(route('packages.show', $package))->assertSee('Local rate from Fixture Desk')->assertSee('NPR 6,000')->assertDontSee('USD 100');
        $this->get(route('packages.index', ['view' => 'all', 'budget' => 6500]))->assertSee('Valley Walk');
        $this->get(route('packages.index', ['view' => 'all', 'budget' => 5500]))->assertDontSee('Valley Walk');
    }

    public function test_no_local_price_is_guessed_for_a_helicopter_tour(): void
    {
        $package = $this->package('heli', 'Helicopter Tour (synthetic)');

        $this->actingAs(User::factory()->create(['nationality' => 'nepali']))->get(route('packages.show', $package))->assertSee('Local rate not available')->assertDontSee('USD 100');
    }

    public function test_the_administrator_can_set_and_remove_a_local_price(): void
    {
        $package = $this->package();
        $admin = User::factory()->create(['role' => 'admin']);
        $url = route('admin.travel-packages.local-price', $package);

        $this->actingAs($admin)->put($url, ['min_npr' => 8000, 'max_npr' => 7000, 'source_name' => 'Desk', 'checked_on' => today()->toDateString()])->assertSessionHasErrors('max_npr');
        $this->put($url, ['min_npr' => 8000, 'source_name' => 'Desk', 'checked_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(8000, $package->localPrice()->value('min_npr'));
        $this->put($url, ['min_npr' => ''])->assertSessionHasNoErrors();
        $this->assertNull($package->localPrice()->first());
    }

    public function test_the_csv_import_writes_nothing_when_a_row_is_wrong(): void
    {
        $package = $this->package();
        $file = tempnam(sys_get_temp_dir(), 'prices');
        $header = 'slug,min_npr,source_name,checked_on'."\n";

        file_put_contents($file, $header.'valley-walk,7000,Desk,'.today()->toDateString()."\n".'missing,7000,Desk,'.today()->toDateString()."\n");
        $this->artisan('catalog:local-prices', ['file' => $file])->assertFailed();
        $this->assertNull($package->localPrice()->first());

        file_put_contents($file, $header.'valley-walk,7000,Desk,'.today()->toDateString()."\n");
        $this->artisan('catalog:local-prices', ['file' => $file])->assertSuccessful();
        $this->assertSame(7000, $package->localPrice()->value('min_npr'));
        unlink($file);
    }
}
