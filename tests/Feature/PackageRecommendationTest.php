<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\InterestTag;
use App\Models\TravelPackage;
use App\Models\Trip;
use App\Models\User;
use App\Services\Recommendations\PackageRecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Phase 2: ranking, filtering and browsing of published packages. Itinerary generation is not involved. */
class PackageRecommendationTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, InterestTag> */
    private array $tags = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['cultural-heritage' => 'Culture & Heritage', 'wildlife-and-safari' => 'Wildlife & Safari', 'trekking-and-hiking' => 'Trekking & Hiking', 'lakes-and-boating' => 'Lakes & Water Activities'] as $slug => $name) {
            $this->tags[$slug] = InterestTag::create(compact('name', 'slug') + ['is_active' => true]);
        }
    }

    public function test_travellers_with_different_interests_get_different_first_choices_with_a_reason(): void
    {
        $this->catalog();
        foreach (['cultural-heritage' => ['Valley Heritage Walk', 'Matches: Culture &amp; Heritage'], 'wildlife-and-safari' => ['Jungle Safari', 'Matches: Wildlife &amp; Safari'],
            'trekking-and-hiking' => ['High Ridge Trek', 'Matches: Trekking &amp; Hiking']] as $slug => [$name, $reason]) {
            $user = $this->traveler([$slug]);
            $this->assertSame($name, $this->names($user)[0], $slug);
            $this->actingAs($user)->get(route('packages.index'))->assertOk()->assertSee('Recommended for you')->assertDontSee($reason, false);
            $this->assertStringStartsWith(html_entity_decode($reason), app(PackageRecommendationService::class)->recommend($user)['items'][0]['reason']);
        }
    }

    public function test_travel_history_changes_the_ranking_of_an_otherwise_equal_traveller(): void
    {
        $this->catalog();
        $new = $this->traveler();
        $experienced = $this->traveler();
        $pokhara = Destination::create(['name' => 'Pokhara', 'slug' => 'pokhara', 'destination_type' => 'city', 'latitude' => 28.21, 'longitude' => 83.96, 'is_active' => true]);
        $trip = $this->trip($experienced, $pokhara, now()->subDays(40), 3);
        $trip->interests()->attach($this->tags['lakes-and-boating']->id, ['importance_weight' => 1]);

        $this->assertFalse(app(PackageRecommendationService::class)->recommend($new)['personalized']);
        $result = app(PackageRecommendationService::class)->recommend($experienced);
        $this->assertTrue($result['personalized']);
        $this->assertSame('Lakeside Days', $this->names($experienced)[0]);
        $this->assertStringContainsString('Goes to Pokhara, where you have travelled before', $result['items'][0]['reason']);
        $this->assertStringContainsString('About as long as your past trips', $result['items'][0]['reason']);
    }

    public function test_the_next_trip_sets_destination_duration_and_same_currency_budget(): void
    {
        $this->catalog();
        $user = $this->traveler();
        $chitwan = Destination::create(['name' => 'Bharatpur', 'slug' => 'bharatpur', 'destination_type' => 'city', 'latitude' => 27.68, 'longitude' => 84.43, 'is_active' => true]);
        $trip = $this->trip($user, $chitwan, now()->addDays(20), 4, ['budget_amount' => 1000, 'budget_currency' => 'USD', 'traveler_count' => 2]);

        $first = app(PackageRecommendationService::class)->recommend($user)['items'][0];
        $this->assertSame('Jungle Safari', $this->names($user)[0]);
        $this->assertSame('Goes to Bharatpur, like your planned trip · Fits your 4-day trip · Within your budget', $first['reason']);

        // Prices are never converted: a rupee budget says nothing about a dollar price.
        $trip->update(['budget_currency' => 'NPR']);
        $this->assertStringNotContainsString('budget', app(PackageRecommendationService::class)->recommend($user->fresh())['items'][0]['reason']);
    }

    public function test_saved_and_viewed_packages_shape_the_ranking_and_can_be_listed(): void
    {
        $packages = $this->catalog();
        $user = $this->traveler();
        $this->post(route('packages.save', $packages['Jungle Safari']))->assertRedirect(route('login'));
        $this->actingAs($user)->get(route('packages.show', $packages['Lakeside Days']))->assertOk()->assertSee('Save package');
        $this->get(route('packages.show', $packages['Lakeside Days']));
        $this->assertDatabaseHas('travel_package_activity', ['user_id' => $user->id, 'travel_package_id' => $packages['Lakeside Days']->id, 'view_count' => 2, 'saved_at' => null]);

        $this->post(route('packages.save', $packages['Jungle Safari']))->assertRedirect();
        $first = app(PackageRecommendationService::class)->recommend($user)['items'][0];
        $this->assertSame($packages['Jungle Safari']->id, $first['id']);
        $this->assertStringStartsWith('You saved this package', $first['reason']);
        $this->get(route('packages.index', ['saved' => 1]))->assertOk()->assertSee('Saved packages')->assertSee('Jungle Safari')->assertDontSee('Lakeside Days');
        $this->get(route('traveler.saved-places.index'))->assertOk()->assertSee('Jungle Safari')->assertSee('Remove saved package')->assertDontSee('Lakeside Days');
        $this->assertSame([], app(PackageRecommendationService::class)->matching(['saved' => true], $this->traveler())->all(), 'Saved packages stay private.');

        $this->delete(route('packages.unsave', $packages['Jungle Safari']))->assertRedirect();
        $this->assertDatabaseMissing('travel_package_activity', ['user_id' => $user->id, 'travel_package_id' => $packages['Jungle Safari']->id, 'saved_at' => now()]);
        $this->get(route('packages.index', ['saved' => 1]))->assertDontSee('Jungle Safari');
        $this->get(route('traveler.saved-places.index'))->assertSee('No saved packages yet')->assertDontSee('Jungle Safari');
    }

    public function test_destination_and_duration_filters_apply_to_both_views(): void
    {
        $this->catalog();
        foreach ([[], ['view' => 'all']] as $view) {
            $this->get(route('packages.index', ['region' => 'Pokhara'] + $view))->assertOk()->assertSee('Lakeside Days')->assertDontSee('Jungle Safari');
            $this->get(route('packages.index', ['duration' => '8-14'] + $view))->assertSee('High Ridge Trek')->assertDontSee('Lakeside Days');
            $this->get(route('packages.index', ['duration' => '4-7'] + $view))->assertSee('Jungle Safari')->assertDontSee('High Ridge Trek');
            // Search covers the places a package visits, not only its name.
            $this->get(route('packages.index', ['q' => 'Sauraha'] + $view))->assertSee('Jungle Safari')->assertDontSee('Lakeside Days');
        }
        $this->get(route('packages.index', ['duration' => 'forever']))->assertSessionHasErrors('duration');
        $this->get(route('packages.index', ['region' => 'Pokhara', 'duration' => '22-plus']))->assertSee('No packages match these filters');
    }

    public function test_budget_pace_and_interest_filters(): void
    {
        $this->actingAs(User::factory()->create(['nationality' => 'foreigner']));
        $this->catalog();
        $this->package('Unpriced Walk', 'tour', 'Pokhara', 2, 'easy', null, ['Lakeside stroll']);
        $this->get(route('packages.index', ['budget' => 350]))->assertSee('Lakeside Days')->assertSee('Valley Heritage Walk')->assertDontSee('High Ridge Trek')->assertDontSee('Unpriced Walk');
        $this->get(route('packages.index', ['pace' => 'packed']))->assertSee('High Ridge Trek')->assertDontSee('Lakeside Days');
        $this->get(route('packages.index', ['pace' => 'relaxed']))->assertSee('Lakeside Days')->assertDontSee('High Ridge Trek');
        $this->get(route('packages.index', ['interests' => [$this->tags['wildlife-and-safari']->id]]))->assertSee('Jungle Safari')
            ->assertDontSee('Matches:')->assertDontSee('Valley Heritage Walk');
        $this->get(route('packages.index', ['budget' => 'cheap']))->assertSessionHasErrors('budget');
    }

    public function test_popularity_orders_packages_when_there_is_no_strong_match(): void
    {
        $packages = $this->catalog();
        $guest = app(PackageRecommendationService::class)->recommend(null);
        $this->assertFalse($guest['personalized']);
        $this->assertStringStartsWith('Easy 1-day cultural tour in Kathmandu Valley', $guest['items'][0]['reason']);

        foreach (range(1, 2) as $ignored) {
            app(PackageRecommendationService::class)->recordView($this->traveler(), $packages['High Ridge Trek']);
        }
        $result = app(PackageRecommendationService::class)->recommend(null);
        $this->assertSame([$packages['High Ridge Trek']->id, 'Popular with other travellers'], [$result['items'][0]['id'], $result['items'][0]['reason']]);
        $this->get(route('packages.index'))->assertSee('Good places to start')->assertDontSee('Recommended for you');
        $this->actingAs($this->traveler())->get(route('packages.index'))->assertOk()->assertSee('No close match to your preferences yet')->assertDontSee('Popular with other travellers');
    }

    public function test_a_short_varied_list_comes_first_and_view_all_reaches_every_package(): void
    {
        foreach (range(1, 30) as $number) {
            $this->package('Bulk Tour '.str_pad((string) $number, 2, '0', STR_PAD_LEFT), 'cultural_tour', $number <= 20 ? 'Kathmandu Valley' : 'Region '.$number, 3, 'easy', 100, ['Temple visit']);
        }
        $hidden = $this->package('Hidden Tour', 'tour', 'Pokhara', 3, 'easy', 100, ['Boat ride']);
        $hidden->forceFill(['is_published' => false])->save();

        $items = app(PackageRecommendationService::class)->recommend($this->traveler(['cultural-heritage']))['items'];
        $this->assertCount(config('package_recommendations.limit'), $items);
        $this->assertGreaterThanOrEqual(6, count($items));
        $this->assertLessThanOrEqual(12, count($items));
        $this->assertSame(3, TravelPackage::whereKey(array_column($items, 'id'))->where('region', 'Kathmandu Valley')->count());

        $this->get(route('packages.index'))->assertSee('View all 30');
        $pages = $this->get(route('packages.index', ['view' => 'all']))->assertSee('All packages')->getContent()
            .$this->get(route('packages.index', ['view' => 'all', 'page' => 2]))->getContent();
        foreach (range(1, 30) as $number) {
            $this->assertStringContainsString('Bulk Tour '.str_pad((string) $number, 2, '0', STR_PAD_LEFT), $pages);
        }
        $this->assertStringNotContainsString('Hidden Tour', $pages);
    }

    public function test_recommendations_and_itinerary_generation_do_not_use_each_other(): void
    {
        $planning = implode('', array_map(file_get_contents(...), [...glob(app_path('Services/Planning/*.php')), app_path('Jobs/GenerateItinerary.php')]));
        $this->assertStringNotContainsString('PackageRecommendationService', $planning);
        $this->assertStringNotContainsString('travel_package_activity', $planning);
        $this->assertStringNotContainsString('Services\Planning', file_get_contents(app_path('Services/Recommendations/PackageRecommendationService.php')));

        $this->catalog();
        $this->actingAs($this->traveler(['cultural-heritage']))->get(route('packages.index'))->assertOk();
        foreach (['trips', 'generation_runs', 'itinerary_versions', 'jobs'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
    }

    /** @return array<string, TravelPackage> */
    private function catalog(): array
    {
        return [
            'Valley Heritage Walk' => $this->package('Valley Heritage Walk', 'cultural_tour', 'Kathmandu Valley', 1, 'easy', 90, ['Durbar square and old town']),
            'Jungle Safari' => $this->package('Jungle Safari', 'tour', 'Chitwan National Park', 4, 'easy', 400, ['Drive to Sauraha', 'Jeep safari', 'Rhino walk', 'Drive to Kathmandu']),
            'Lakeside Days' => $this->package('Lakeside Days', 'tour', 'Pokhara', 3, 'easy', 300, ['Boat on the lake', 'Lake shore', 'Lake morning']),
            'High Ridge Trek' => $this->package('High Ridge Trek', 'trek', 'Annapurna Region', 12, 'hard', 1500, ['Trail to camp', 'Trail to the pass']),
        ];
    }

    private function package(string $name, string $type, string $region, int $days, string $difficulty, ?int $price, array $titles): TravelPackage
    {
        $slug = Str::slug($name);
        $url = 'https://operator.test/'.$slug;
        $package = TravelPackage::create(['name' => $name, 'slug' => $slug, 'package_type' => $type, 'region' => $region, 'duration_days' => $days, 'difficulty' => $difficulty,
            'published_price' => $price, 'price_currency' => $price ? 'USD' : null, 'source_key' => 'fixture', 'source_name' => 'Fixture Operator', 'source_url' => $url,
            'source_url_hash' => hash('sha256', $url), 'external_id' => $slug, 'import_status' => 'created', 'source_hash' => str_repeat('a', 64), 'imported_at' => now(), 'attribution' => 'Fixture Operator']);
        $package->forceFill(['is_published' => true, 'review_status' => 'reviewed'])->save();
        foreach ($titles as $index => $title) {
            $package->days()->create(['source_order' => $index + 1, 'day_number' => $index + 1, 'title' => $title, 'source_url' => $url]);
        }

        return $package;
    }

    private function traveler(array $interests = []): User
    {
        $user = User::factory()->create();
        foreach ($interests as $slug) {
            $user->defaultInterests()->attach($this->tags[$slug]->id, ['weight' => 1]);
        }

        return $user;
    }

    private function trip(User $user, Destination $destination, $start, int $days, array $attributes = []): Trip
    {
        $trip = $user->trips()->create($attributes + ['status' => 'planned', 'title' => 'Fixture trip', 'destination_id' => $destination->id, 'trip_type' => 'city', 'traveler_count' => 1,
            'start_date' => $start->toDateString(), 'end_date' => $start->copy()->addDays($days - 1)->toDateString()]);
        $trip->destinations()->attach($destination->id, ['sequence' => 1]);

        return $trip;
    }

    /** @return list<string> */
    private function names(User $user): array
    {
        return array_map(fn ($item) => TravelPackage::find($item['id'])->name, app(PackageRecommendationService::class)->recommend($user)['items']);
    }
}
