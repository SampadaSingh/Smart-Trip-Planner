<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The dashboard leads with the trip that matters now and points out clashes and money still to settle. */
class TravelerDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(6, 0));
        $this->user = User::factory()->create();
    }

    private function trip(string $title, string $start, string $end, ?User $owner = null): Trip
    {
        return Trip::create(['user_id' => ($owner ?? $this->user)->id, 'title' => $title, 'status' => 'planned', 'timezone' => 'Asia/Kathmandu',
            'start_date' => $start, 'end_date' => $end, 'budget_currency' => 'NPR']);
    }

    public function test_the_trip_under_way_comes_first_and_the_others_are_listed(): void
    {
        $this->trip('Later holiday', '2026-12-20', '2026-12-22');
        $this->trip('Holiday right now', '2026-12-01', '2026-12-03');
        $this->trip('Somebody else', '2026-12-01', '2026-12-03', User::factory()->create());

        $this->actingAs($this->user)->get(route('traveler.dashboard'))->assertOk()
            ->assertSee('Today · Day 2 of 3')
            ->assertSeeInOrder(['Holiday right now', 'Coming up', 'Later holiday'])
            ->assertDontSee('Somebody else')
            ->assertDontSee('Worth checking');
    }

    public function test_trips_with_clashing_dates_are_pointed_out(): void
    {
        $this->trip('First trip', '2026-12-10', '2026-12-14');
        $this->trip('Second trip', '2026-12-14', '2026-12-16');
        $this->trip('Separate trip', '2026-12-20', '2026-12-21');

        $this->actingAs($this->user)->get(route('traveler.dashboard'))->assertOk()
            ->assertSee('Starts in 8 days')
            ->assertSee('2 of your trips overlap')
            ->assertSee('shares dates with');
    }

    public function test_unsettled_shared_expenses_are_pointed_out(): void
    {
        $trip = $this->trip('Shared trip', '2026-12-10', '2026-12-14');
        $guest = $trip->expenseMembers()->create(['name' => 'Guest', 'email' => 'guest@example.com', 'status' => 'pending']);
        $this->actingAs($this->user)->post(route('traveler.expenses.store', $trip), ['description' => 'Dinner', 'expense_date' => '2026-12-10',
            'category' => 'food', 'amount' => '10.00', 'currency' => 'USD', 'paid_by_member_id' => 0, 'split_members' => [0, $guest->id],
            'request_key' => (string) Str::uuid()])->assertSessionHasNoErrors();

        $this->get(route('traveler.dashboard'))->assertOk()
            ->assertSee('USD 5.00 outstanding')
            ->assertSee(route('traveler.expenses.show', $trip), false);
    }
}
