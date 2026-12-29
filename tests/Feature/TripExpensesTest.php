<?php

namespace Tests\Feature;

use App\Models\ExpenseRecord;
use App\Models\Trip;
use App\Models\TripExpenseMember;
use App\Models\User;
use App\Services\Expenses\TripExpenses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TripExpensesTest extends TestCase
{
    use RefreshDatabase;

    private function trip(User $owner): Trip
    {
        return Trip::create(['user_id' => $owner->id, 'title' => 'Shared Nepal holiday', 'start_date' => '2026-12-10', 'end_date' => '2026-12-14', 'budget_currency' => 'NPR', 'budget_amount' => '5000.00']);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace(['description' => 'Group dinner', 'expense_date' => '2026-12-10', 'category' => 'food', 'amount' => '10.00', 'currency' => 'USD', 'paid_by_member_id' => 0, 'split_members' => [0], 'request_key' => (string) Str::uuid()], $overrides);
    }

    private function member(Trip $trip, ?User $user = null): TripExpenseMember
    {
        return $trip->expenseMembers()->create(['name' => $user?->name ?? 'Guest', 'email' => $user?->email ?? Str::uuid().'@example.com', 'user_id' => $user?->id, 'status' => $user ? 'accepted' : 'pending']);
    }

    public function test_workspace_tabs_render_and_keep_other_trips_private(): void
    {
        $user = User::factory()->create();
        $trip = $this->trip($user);
        $private = $this->trip(User::factory()->create());
        $private->update(['title' => 'Private holiday']);
        $this->actingAs($user)->get(route('traveler.expenses.index'))->assertOk()->assertSee($trip->title)->assertDontSee('Private holiday');
        foreach (['overview', 'expenses', 'sharing'] as $tab) {
            $this->get(route('traveler.expenses.show', [$trip, 'tab' => $tab]))->assertOk()->assertSeeInOrder(['Shared expenses', 'Tripmates', 'Balances']);
        }
        $this->get(route('traveler.expenses.show', $private))->assertForbidden();
        $this->assertDatabaseCount('trip_expense_members', 0);
    }

    public function test_equal_splits_preserve_every_cent_and_currencies_never_mix(): void
    {
        $user = User::factory()->create();
        $trip = $this->trip($user);
        $a = $this->member($trip);
        $b = $this->member($trip);
        $data = $this->payload(['split_members' => [0, $a->id, $b->id]]);
        $this->actingAs($user)->post(route('traveler.expenses.store', $trip), $data)->assertRedirect();
        $this->post(route('traveler.expenses.store', $trip), $data)->assertRedirect();
        $record = ExpenseRecord::sole();
        $shares = array_column($record->split_details, 'amount_minor');
        $this->assertSame(1000, array_sum($shares));
        sort($shares);
        $this->assertSame([333, 333, 334], $shares);
        $this->post(route('traveler.expenses.store', $trip), $this->payload(['amount' => '7', 'currency' => 'JPY', 'split_members' => [0, $a->id, $b->id]]))->assertRedirect();
        $ledger = app(TripExpenses::class)->ledger($trip);
        $this->assertSame(['JPY' => 7, 'USD' => 1000], collect($ledger['totals'])->sortKeys()->all());
        foreach ($ledger['balances'] as $balances) {
            $this->assertSame(0, array_sum($balances));
        }
        $this->assertSame(['JPY' => 7, 'USD' => 1000], ExpenseRecord::all()->mapWithKeys(fn ($expense) => [$expense->currency => array_sum(array_column($expense->split_details, 'amount_minor'))])->sortKeys()->all());
        $this->get(route('traveler.expenses.show', [$trip, 'tab' => 'sharing']))->assertOk()->assertSee('Suggested settlements');
    }

    public function test_invalid_money_and_cross_trip_participants_are_rejected(): void
    {
        $user = User::factory()->create();
        $trip = $this->trip($user);
        $foreign = $this->member($this->trip($user));
        $this->actingAs($user)->postJson(route('traveler.expenses.store', $trip), $this->payload(['split_members' => [0, $foreign->id]]))->assertUnprocessable()->assertJsonValidationErrors('split_members');
        $this->postJson(route('traveler.expenses.store', $trip), $this->payload(['paid_by_member_id' => $foreign->id]))->assertUnprocessable();
        foreach ([['amount' => '1.25', 'currency' => 'JPY'], ['amount' => '-1'], ['amount' => '1.001'], ['amount' => '0'], ['currency' => 'BAD'], ['split_members' => []]] as $invalid) {
            $this->postJson(route('traveler.expenses.store', $trip), $this->payload($invalid))->assertUnprocessable();
        }
        $this->assertDatabaseCount('expense_records', 0);
    }

    public function test_an_invitation_appears_in_the_invited_account_only_and_can_be_revoked(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $stranger = User::factory()->create();
        $trip = $this->trip($owner);
        $this->actingAs($owner)->post(route('traveler.expenses.members.store', $trip), ['name' => 'Travel mate', 'email' => strtoupper($guest->email)])->assertRedirect();
        $member = $trip->expenseMembers()->where('email', $guest->email)->sole();
        $this->assertSame($guest->id, $member->user_id);
        $this->actingAs($stranger)->get(route('traveler.dashboard'))->assertDontSee('Trip invitations');
        $this->post(route('traveler.expenses.accept', $member))->assertForbidden();
        $this->post(route('traveler.expenses.decline', $member))->assertForbidden();
        $this->actingAs($guest)->get(route('traveler.expenses.show', $trip))->assertForbidden();
        foreach (['traveler.dashboard', 'traveler.profile', 'traveler.expenses.index'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('Trip invitations')->assertSee($trip->title)->assertSee('trip invitations waiting');
        }
        $this->post(route('traveler.expenses.accept', $member))->assertRedirect(route('traveler.expenses.show', $trip));
        $this->post(route('traveler.expenses.accept', $member))->assertRedirect();
        $this->get(route('traveler.dashboard'))->assertDontSee('Trip invitations');
        $this->get(route('traveler.expenses.index'))->assertOk()->assertSee($trip->title);
        $this->get(route('traveler.expenses.show', $trip))->assertOk();
        $this->putJson(route('traveler.expenses.budget', $trip), ['currency' => 'USD', 'amount' => '100'])->assertForbidden();
        $this->postJson(route('traveler.expenses.members.store', $trip), ['name' => 'Another', 'email' => 'another@example.com'])->assertForbidden();
        $this->get(route('traveler.trips.show', $trip))->assertForbidden();
        $this->actingAs($owner)->delete(route('traveler.expenses.members.destroy', [$trip, $member]))->assertRedirect();
        $this->actingAs($guest)->get(route('traveler.expenses.show', $trip))->assertForbidden();
        $this->post(route('traveler.expenses.accept', $member))->assertForbidden();
    }

    public function test_an_invitation_sent_before_signing_up_is_shown_and_can_be_declined_and_sent_again(): void
    {
        $owner = User::factory()->create();
        $trip = $this->trip($owner);
        $this->actingAs($owner)->post(route('traveler.expenses.members.store', $trip), ['email' => 'later@example.com'])->assertSessionHasNoErrors();
        $member = $trip->expenseMembers()->where('email', 'later@example.com')->sole();
        $this->assertNull($member->user_id);
        $this->assertSame('later', $member->name);

        $guest = User::factory()->create(['email' => 'later@example.com']);
        $this->actingAs($guest)->get(route('traveler.dashboard'))->assertSee('Trip invitations');
        $this->post(route('traveler.expenses.decline', $member))->assertRedirect();
        $this->assertSame('declined', $member->refresh()->status);
        $this->get(route('traveler.dashboard'))->assertDontSee('Trip invitations');
        $this->get(route('traveler.expenses.show', $trip))->assertForbidden();
        $this->post(route('traveler.expenses.accept', $member))->assertForbidden();

        $this->actingAs($owner)->post(route('traveler.expenses.members.store', $trip), ['email' => 'later@example.com'])->assertSessionHasNoErrors();
        $this->assertSame('pending', $member->refresh()->status);
    }

    public function test_expense_edits_are_authorized_revision_checked_and_removals_can_be_undone(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $trip = $this->trip($owner);
        $this->member($trip, $guest);
        $data = $this->payload();
        $this->actingAs($owner)->post(route('traveler.expenses.store', $trip), $data)->assertRedirect();
        $record = ExpenseRecord::sole();
        $this->actingAs($guest)->patchJson(route('traveler.expenses.update', [$trip, $record]), $data + ['revision' => 1])->assertForbidden();
        $this->deleteJson(route('traveler.expenses.destroy', [$trip, $record]))->assertForbidden();
        $this->actingAs($owner)->patch(route('traveler.expenses.update', [$trip, $record]), array_replace($data, ['amount' => '20', 'revision' => 1]))->assertRedirect();
        $this->patchJson(route('traveler.expenses.update', [$trip, $record]), $data + ['revision' => 1])->assertConflict();
        $this->assertSame('20.00', $record->fresh()->amount);
        $this->delete(route('traveler.expenses.destroy', [$trip, $record]))->assertRedirect()->assertSessionHas('undo_expense', $record->id);
        $this->assertSoftDeleted($record);
        $this->post(route('traveler.expenses.restore', [$trip, $record->id]))->assertRedirect();
        $this->assertNotSoftDeleted($record);
        $this->get(route('traveler.expenses.show', [$trip, 'edit' => $record->id]))->assertOk()->assertSee('Edit expense');
    }

    public function test_reimbursements_reduce_debt_without_increasing_spending_and_are_idempotent(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $trip = $this->trip($owner);
        $member = $this->member($trip, $guest);
        $this->actingAs($owner)->post(route('traveler.expenses.store', $trip), $this->payload(['split_members' => [0, $member->id]]))->assertRedirect();
        $ownerMember = $trip->expenseMembers()->where('user_id', $owner->id)->sole();
        $payment = ['from_member_id' => $member->id, 'to_member_id' => $ownerMember->id, 'currency' => 'USD', 'amount' => '5.00', 'paid_on' => '2026-12-11', 'request_key' => (string) Str::uuid()];
        $this->actingAs($guest)->postJson(route('traveler.expenses.settlement', $trip), array_replace($payment, ['amount' => '6']))->assertUnprocessable();
        $this->post(route('traveler.expenses.settlement', $trip), $payment)->assertRedirect();
        $this->post(route('traveler.expenses.settlement', $trip), $payment)->assertRedirect();
        $ledger = app(TripExpenses::class)->ledger($trip);
        $this->assertSame(1000, $ledger['totals']['USD']);
        $this->assertSame(0, array_sum(array_map('abs', $ledger['balances']['USD'])));
        $this->assertSame([], $ledger['suggestions']);
        $this->assertDatabaseCount('expense_settlements', 1);
    }

    public function test_report_is_limited_to_members_and_lists_the_ledger_balances_and_payments(): void
    {
        $owner = User::factory()->create(['name' => 'Asha Rai']);
        $guest = User::factory()->create(['name' => 'Bikash Gurung']);
        $trip = $this->trip($owner);
        $member = $this->member($trip, $guest);
        $pending = $this->member($trip);
        $export = route('traveler.expenses.export', $trip);

        $this->get($export)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($export)->assertForbidden();

        $this->actingAs($owner)->post(route('traveler.expenses.store', $trip), $this->payload(['amount' => '3000', 'currency' => 'NPR', 'split_members' => [0, $member->id, $pending->id]]))->assertRedirect();
        $this->post(route('traveler.expenses.store', $trip), $this->payload(['description' => 'Removed taxi']))->assertRedirect();
        $this->delete(route('traveler.expenses.destroy', [$trip, ExpenseRecord::where('description', 'Removed taxi')->sole()]));
        $ownerMember = $trip->expenseMembers()->where('user_id', $owner->id)->sole();
        $this->actingAs($guest)->post(route('traveler.expenses.settlement', $trip), ['from_member_id' => $member->id, 'to_member_id' => $ownerMember->id, 'currency' => 'NPR', 'amount' => '400', 'paid_on' => '2026-12-11', 'request_key' => (string) Str::uuid()])->assertRedirect();

        $response = $this->get($export)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee($trip->title)->assertSee('Dec 10, 2026 – Dec 14, 2026')->assertSee('Exported ')
            ->assertSeeInOrder(['Tripmates', 'Bikash Gurung, Guest, Asha Rai'])
            ->assertSeeInOrder(['Total expenses', 'NPR 3,000.00'])
            ->assertSeeInOrder(['Expense ledger', 'Group dinner', 'Asha Rai', 'Bikash Gurung: NPR 1,000.00'])
            ->assertSeeInOrder(['Current balances', 'Owes NPR 600.00', 'Owes NPR 1,000.00', 'Should receive NPR 1,600.00'])
            ->assertSeeInOrder(['Suggested settlements', 'Bikash Gurung owes Asha Rai NPR 600.00'])
            ->assertSeeInOrder(['Recorded reimbursements', 'Dec 11, 2026', 'NPR 400.00'])
            ->assertDontSee('Removed taxi')->assertDontSee($owner->email)->assertDontSee($pending->email)->assertDontSee('invitations');
        $this->assertStringNotContainsString($guest->email, $response->getContent());

        $member->update(['status' => 'revoked']);
        $this->get($export)->assertForbidden();
        $trip->forceFill(['archived_at' => now()])->save();
        $this->actingAs($owner)->get($export)->assertForbidden();
    }

    public function test_overview_totals_spending_and_outstanding_money_per_trip(): void
    {
        $owner = User::factory()->create();
        $trip = $this->trip($owner);
        $member = $this->member($trip);
        $this->actingAs($owner)->post(route('traveler.expenses.store', $trip), $this->payload(['split_members' => [0, $member->id]]))->assertRedirect();
        $this->get(route('traveler.expenses.index'))->assertOk()->assertViewHas('spent', ['USD' => 1000])->assertViewHas('outstanding', ['USD' => 500])
            ->assertViewHas('rows', fn (array $rows) => $rows[$trip->id]['tripmates'] === 2 && $rows[$trip->id]['own'] === ['USD' => 500])
            ->assertSee('You get USD 5.00');
    }

    public function test_budget_overrides_and_estimates_use_only_the_active_itinerary(): void
    {
        $owner = User::factory()->create();
        $trip = $this->trip($owner);
        foreach (['superseded', 'active', 'draft'] as $index => $status) {
            $version = DB::table('itinerary_versions')->insertGetId(['trip_id' => $trip->id, 'version_number' => $index + 1, 'version_reason' => 'initial', 'status' => $status, 'created_by_user_id' => $owner->id]);
            DB::table('expense_estimates')->insert(['itinerary_version_id' => $version, 'category' => 'food', 'description' => $status.' meal', 'quantity' => 1, 'unit_cost' => 100, 'total_cost' => 100, 'currency' => 'NPR']);
        }
        $this->actingAs($owner)->put(route('traveler.expenses.budget', $trip), ['currency' => 'NPR', 'amount' => '6000'])->assertRedirect();
        $this->put(route('traveler.expenses.budget', $trip), ['currency' => 'EUR', 'amount' => '200'])->assertRedirect();
        $ledger = app(TripExpenses::class)->ledger($trip);
        $this->assertSame(['NPR' => 10000], $ledger['estimated']);
        $this->assertSame(['EUR' => 20000, 'NPR' => 600000], collect($ledger['budgets'])->sortKeys()->all());
        $this->assertSame('5000.00', $trip->fresh()->budget_amount);
        $this->get(route('traveler.expenses.show', $trip))->assertOk()->assertSee('active meal')->assertDontSee('superseded meal')->assertDontSee('draft meal');
    }
}
