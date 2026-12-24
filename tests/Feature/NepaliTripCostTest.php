<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Services\Planning\ItineraryInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ItineraryFixture;
use Tests\TestCase;

class NepaliTripCostTest extends TestCase
{
    use RefreshDatabase;

    public function test_admission_is_the_travellers_ticket_times_the_group_size(): void
    {
        $this->travelTo('2026-12-01');
        $catalog = ItineraryFixture::catalog();
        $traveler = ItineraryFixture::traveler();
        $place = $catalog['places'][0];
        $place->update(['entrance_fee' => '400.00', 'nepali_entrance_fee' => '150.00', 'fee_basis' => 'per_person', 'fee_currency' => 'NPR']);

        $this->actingAs($traveler)->post(route('traveler.trips.store'), ItineraryFixture::draft($catalog, ['traveler_count' => 3]))->assertSessionHasNoErrors();
        $trip = Trip::latest('id')->firstOrFail();
        $trip->attractions()->sync([$place->id => ['preference_type' => 'must_visit', 'is_selected' => true]]);
        $cost = function (?string $nationality) use ($trip, $traveler, $place): int {
            $traveler->forceFill(['nationality' => $nationality])->save();
            $input = app(ItineraryInput::class)->capture($trip->fresh());

            return collect($input['attractions'])->firstWhere('id', $place->id)['cost_minor'];
        };

        // Three travellers, in paisa.
        $this->assertSame(45000, $cost('nepali'));
        $this->assertSame(120000, $cost('foreigner'));
        $this->assertSame(120000, $cost(null));
    }
}
