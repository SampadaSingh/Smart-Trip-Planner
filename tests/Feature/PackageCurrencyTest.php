<?php

namespace Tests\Feature;

use App\Models\TravelPackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PackageCurrencyTest extends TestCase
{
    use RefreshDatabase;

    private function package(): TravelPackage
    {
        return TravelPackage::forceCreate(['name' => 'Valley Walk (synthetic)', 'slug' => 'valley-walk', 'external_id' => 'valley', 'import_status' => 'imported', 'source_hash' => hash('sha256', 'walk'), 'imported_at' => now(), 'attribution' => 'Synthetic.', 'package_type' => 'tour',
            'published_price' => 100, 'price_currency' => 'USD', 'is_published' => true, 'review_status' => 'reviewed',
            'source_key' => 'fixture', 'source_name' => 'Fixture', 'source_url' => 'https://example.test/valley', 'source_url_hash' => hash('sha256', 'valley')]);
    }

    public function test_prices_and_budget_use_the_chosen_currency(): void
    {
        $this->actingAs(User::factory()->create(['nationality' => 'foreigner']));
        $package = $this->package();
        Http::fake(['*' => Http::response(['data' => ['payload' => [['date' => '2026-12-22', 'rates' => [
            ['currency' => ['iso3' => 'USD', 'unit' => 1], 'buy' => '149.00', 'sell' => '151.00'],
        ]]]]])]);

        $this->get(route('packages.index', ['view' => 'all']))->assertOk()->assertSee('USD 100')->assertDontSee('NPR 15,000');
        Http::assertNothingSent();

        $this->get(route('packages.index', ['view' => 'all', 'currency' => 'NPR']))->assertOk()->assertSee('NPR 15,000')->assertSee('from about');
        // Remembered for the next page, and the budget is read in that currency.
        $this->get(route('packages.show', $package))->assertOk()->assertSee('NPR 15,000')->assertSee('Converted from USD 100');
        $this->get(route('packages.index', ['view' => 'all', 'budget' => 16000]))->assertSee('Valley Walk');
        $this->get(route('packages.index', ['view' => 'all', 'budget' => 14000]))->assertDontSee('Valley Walk');
        Http::assertSentCount(1);
    }

    public function test_prices_stay_in_usd_when_rates_cannot_be_read(): void
    {
        $this->actingAs(User::factory()->create(['nationality' => 'foreigner']));
        $this->package();
        Http::fake(['*' => Http::response([], 500)]);

        $this->get(route('packages.index', ['view' => 'all', 'currency' => 'NPR']))->assertOk()->assertSee('USD 100')->assertDontSee('from about');
    }
}
