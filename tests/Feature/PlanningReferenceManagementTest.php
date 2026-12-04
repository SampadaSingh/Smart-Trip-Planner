<?php

namespace Tests\Feature;

use App\Models\AttractionCategory;
use App\Models\InterestTag;
use App\Models\TransportMode;
use App\Models\TransportRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PlanningCatalogFixture;
use Tests\TestCase;

class PlanningReferenceManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function rate(TransportMode $mode, array $changes = []): array
    {
        return array_replace(['transport_mode_id' => $mode->id, 'rate_method' => 'fixed', 'base_fare' => '100.00', 'currency' => 'NPR', 'fare_basis' => 'per_vehicle', 'effective_from' => '2026-01-01', 'effective_to' => '2026-12-31', 'verified_at' => today()->toDateString(), 'source_notes' => PlanningCatalogFixture::EVIDENCE, 'is_active' => 1], $changes);
    }

    public function test_reference_policies_and_endpoints_allow_only_active_administrators(): void
    {
        $admin = $this->admin();
        $traveler = User::factory()->create();
        $inactive = User::factory()->create(['role' => 'admin', 'is_active' => false]);
        foreach ([AttractionCategory::class, InterestTag::class, TransportMode::class, TransportRate::class] as $class) {
            $this->assertTrue(Gate::forUser($admin)->allows('create', $class));
            $this->assertFalse(Gate::forUser($traveler)->allows('create', $class));
            $this->assertFalse(Gate::forUser($inactive)->allows('create', $class));
        }
        foreach (['categories', 'interests', 'transport-modes', 'transport-rates'] as $kind) {
            $url = route('admin.geographic.references.index', $kind);
            $this->get($url)->assertRedirect(route('login'));
            $this->actingAs($traveler)->get($url)->assertForbidden();
            $this->post($url, [])->assertForbidden();
            $this->actingAs($inactive)->get($url)->assertForbidden();
            $this->post($url, [])->assertForbidden();
            $this->actingAs($admin)->get($url)->assertOk();
            $this->get(route('admin.geographic.references.create', $kind))->assertOk();
            $this->app['auth']->forgetGuards();
        }
    }

    public function test_category_and_interest_create_edit_and_deactivate_preserve_attraction_associations(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $this->actingAs($this->admin());
        foreach (['categories' => $place->category, 'interests' => $place->tags()->firstOrFail()] as $kind => $reference) {
            $this->put(route('admin.geographic.references.update', ['kind' => $kind, 'reference' => $reference->id]), ['name' => 'Updated '.$kind, 'slug' => $reference->slug, 'description' => 'Reviewed reference notes', 'is_active' => 0])->assertSessionHasNoErrors()->assertRedirect();
            $this->get(route('admin.geographic.references.edit', ['kind' => $kind, 'reference' => $reference->id]))->assertOk()->assertSee('Reviewed reference notes');
            $this->assertFalse($reference->fresh()->is_active);
            $this->put(route('admin.geographic.references.update', ['kind' => $kind, 'reference' => $reference->id]), ['name' => 'Updated '.$kind, 'slug' => $reference->slug])->assertSessionHasNoErrors();
            $this->assertFalse($reference->fresh()->is_active, 'Omitting visibility must preserve an inactive reference.');
            $this->post(route('admin.geographic.references.store', $kind), ['name' => 'New '.$kind, 'slug' => 'new-'.$kind, 'is_active' => 1])->assertSessionHasNoErrors()->assertRedirect();
            $this->postJson(route('admin.geographic.references.store', $kind), ['name' => 'Duplicate slug', 'slug' => 'new-'.$kind])->assertUnprocessable()->assertJsonValidationErrors('slug');
        }
        $this->assertSame($place->category_id, $place->fresh()->category_id);
        $this->assertSame(1, $place->tags()->count());
        $this->assertDatabaseCount('admin_activity_logs', 6);
    }

    public function test_transport_choices_only_expose_configured_profiles_and_preserve_legacy_rows(): void
    {
        $this->actingAs($this->admin())->post(route('admin.geographic.references.store', 'transport-modes'), ['name' => 'Road driving', 'mode_code' => 'driving', 'routing_profile' => 'driving', 'is_active' => 1])->assertSessionHasNoErrors();
        $mode = TransportMode::sole();
        $this->postJson(route('admin.geographic.references.store', 'transport-modes'), ['name' => 'Unsupported walking', 'mode_code' => 'walking', 'routing_profile' => 'walking', 'is_active' => 1])->assertUnprocessable()->assertJsonValidationErrors('routing_profile');
        $legacy = TransportMode::create(['name' => 'Legacy unmapped reference', 'mode_code' => 'legacy', 'is_active' => true]);
        $traveler = User::factory()->create();
        $traveler->preferences()->create(['default_transport_mode_id' => $legacy->id]);
        $this->actingAs($traveler)->get(route('traveler.profile'))->assertOk()->assertSee('Road driving')->assertDontSee('<option value="'.$legacy->id.'"', false);
        $this->putJson(route('traveler.profile.update'), ['name' => $traveler->name, 'email' => $traveler->email, 'preferred_currency' => 'NPR', 'default_travel_pace' => 'balanced', 'indoor_outdoor_preference' => 'mixed', 'default_transport_mode_id' => $legacy->id])->assertUnprocessable()->assertJsonValidationErrors('default_transport_mode_id');
        $this->assertDatabaseHas('user_preferences', ['user_id' => $traveler->id, 'default_transport_mode_id' => $legacy->id]);
        config(['geographic.osrm.profiles' => []]);
        $this->assertFalse($mode->fresh()->isSupported());
        $this->assertSame(0, TransportMode::supported()->count());
        $this->postJson(route('api.routes.calculate'), ['profile' => 'driving', 'points' => [['latitude' => 27.7, 'longitude' => 85.3], ['latitude' => 27.8, 'longitude' => 85.4]]])->assertUnprocessable()->assertJsonValidationErrors('profile');
    }

    public function test_unknown_rates_require_explicit_fares_and_sourced_zero_is_allowed(): void
    {
        $mode = TransportMode::create(['name' => 'Driving', 'mode_code' => 'driving', 'routing_profile' => 'driving', 'is_active' => true]);
        $this->actingAs($this->admin());
        $this->postJson(route('admin.geographic.references.store', 'transport-rates'), $this->rate($mode, ['base_fare' => null]))->assertUnprocessable()->assertJsonValidationErrors('base_fare');
        $this->post(route('admin.geographic.references.store', 'transport-rates'), $this->rate($mode, ['base_fare' => '0']))->assertSessionHasNoErrors()->assertRedirect();
        $rate = TransportRate::sole();
        $this->assertSame('0.00', $rate->base_fare);
        $this->assertNull($rate->minimum_fare);
        $this->get(route('admin.geographic.references.edit', ['kind' => 'transport-rates', 'reference' => $rate->id]))->assertOk()->assertSee(PlanningCatalogFixture::EVIDENCE);
        $this->postJson(route('admin.geographic.references.store', 'transport-rates'), $this->rate($mode, ['effective_from' => '2026-12-31', 'effective_to' => '2027-01-01']))->assertUnprocessable()->assertJsonValidationErrors('effective_from');
        $this->post(route('admin.geographic.references.store', 'transport-rates'), $this->rate($mode, ['effective_from' => '2027-01-01', 'effective_to' => null]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('transport_rates', 2);
    }

    public function test_unmapped_transport_mode_can_hold_a_price_without_becoming_a_routable_choice(): void
    {
        $mode = TransportMode::create(['name' => 'Unmapped legacy mode', 'mode_code' => 'legacy', 'is_active' => true]);
        $this->actingAs($this->admin())->post(route('admin.geographic.references.store', 'transport-rates'), $this->rate($mode))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('transport_rates', ['transport_mode_id' => $mode->id]);
        $this->assertFalse($mode->isSupported());
    }

    public function test_admin_can_edit_fuel_assumptions_and_reject_an_incomplete_fuel_rule(): void
    {
        $mode = TransportMode::create(['name' => 'Private car', 'mode_code' => 'private-car', 'routing_profile' => 'driving', 'is_active' => true]);
        $admin = $this->admin();
        $data = $this->rate($mode, [
            'rate_method' => 'per_km', 'base_fare' => '0.00', 'rate_per_km' => '16.00',
            'cost_kind' => 'operating', 'is_estimate' => 1, 'fuel_price_per_liter' => '200.00',
            'fuel_liters_per_100km' => '8.00', 'capacity_per_vehicle' => 4,
        ]);
        $this->actingAs($admin)->postJson(route('admin.geographic.references.store', 'transport-rates'), array_replace($data, ['fuel_liters_per_100km' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('fuel_price_per_liter');
        $this->post(route('admin.geographic.references.store', 'transport-rates'), $data)->assertSessionHasNoErrors();
        $rate = TransportRate::sole();

        $this->put(route('admin.geographic.references.update', ['kind' => 'transport-rates', 'reference' => $rate->id]),
            array_replace($data, ['fuel_price_per_liter' => '250.00']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('transport_rates', ['id' => $rate->id, 'fuel_price_per_liter' => '250.00',
            'fuel_liters_per_100km' => '8.00', 'capacity_per_vehicle' => 4, 'is_estimate' => 1]);
    }

    public function test_rate_updates_preserve_omitted_destination_scope_and_compare_the_correct_period(): void
    {
        $place = PlanningCatalogFixture::attraction();
        $mode = TransportMode::create(['name' => 'Driving', 'mode_code' => 'driving', 'routing_profile' => 'driving', 'is_active' => true]);
        $this->actingAs($this->admin())->post(route('admin.geographic.references.store', 'transport-rates'), $this->rate($mode, ['destination_id' => $place->destination_id]))->assertSessionHasNoErrors();
        $scoped = TransportRate::sole();
        $this->post(route('admin.geographic.references.store', 'transport-rates'), $this->rate($mode))->assertSessionHasNoErrors();
        $this->put(route('admin.geographic.references.update', ['kind' => 'transport-rates', 'reference' => $scoped->id]), $this->rate($mode, ['base_fare' => '120.00']))->assertSessionHasNoErrors();
        $this->assertSame($place->destination_id, $scoped->fresh()->destination_id);
        $invalidPeriod = $this->rate($mode, ['effective_from' => '2027-01-01']);
        unset($invalidPeriod['effective_to']);
        $this->putJson(route('admin.geographic.references.update', ['kind' => 'transport-rates', 'reference' => $scoped->id]), $invalidPeriod)->assertUnprocessable()->assertJsonValidationErrors('effective_to');
    }

    #[DataProvider('invalidRates')]
    public function test_invalid_rates_do_not_create_records(array $changes, string $field): void
    {
        $mode = TransportMode::create(['name' => 'Driving', 'mode_code' => 'driving', 'routing_profile' => 'driving', 'is_active' => true]);
        $this->actingAs($this->admin())->postJson(route('admin.geographic.references.store', 'transport-rates'), $this->rate($mode, $changes))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('transport_rates', 0);
    }

    public static function invalidRates(): array
    {
        return [
            'negative fare' => [['base_fare' => '-1'], 'base_fare'],
            'imprecise fare' => [['base_fare' => '1.001'], 'base_fare'],
            'unknown currency' => [['currency' => 'ZZZ'], 'currency'],
            'unknown basis' => [['fare_basis' => null], 'fare_basis'],
            'per-person mismatch' => [['rate_method' => 'per_person', 'fare_basis' => 'per_vehicle'], 'fare_basis'],
            'missing distance rate' => [['rate_method' => 'per_km'], 'rate_per_km'],
            'reversed dates' => [['effective_to' => '2025-01-01'], 'effective_to'],
            'missing source' => [['source_notes' => null], 'source_notes'],
            'missing verification' => [['verified_at' => null], 'verified_at'],
        ];
    }
}
