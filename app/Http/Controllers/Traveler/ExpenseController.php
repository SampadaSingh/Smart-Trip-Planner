<?php

namespace App\Http\Controllers\Traveler;

use App\Http\Controllers\Controller;
use App\Http\Requests\Traveler\ExpenseRequest;
use App\Models\ExpenseRecord;
use App\Models\Trip;
use App\Models\TripExpenseMember;
use App\Services\Expenses\ExpenseMoney;
use App\Services\Expenses\TripExpenses;
use App\Services\TripLifecycle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExpenseController extends Controller
{
    public function index(Request $request, TripExpenses $expenses)
    {
        $query = Trip::where(fn ($q) => $q->where('user_id', $request->user()->id)
            ->orWhereHas('expenseMembers', fn ($members) => $members->where('user_id', $request->user()->id)->where('status', 'accepted')))
            ->whereNull('archived_at')->with('user')->orderByDesc('start_date')->orderByDesc('id');
        $trips = (clone $query)->paginate(20);

        $rows = [];
        $activeTrips = 0;
        $spent = $outstanding = [];
        // The summary covers every trip, not only the page that is shown.
        foreach ($query->get() as $trip) {
            $ledger = $expenses->ledger($trip);
            $state = $trip->state();
            $activeTrips += $state === TripLifecycle::COMPLETED ? 0 : 1;
            $owed = $expenses->outstanding($ledger['balances']);
            foreach ($ledger['totals'] as $currency => $amount) {
                $spent[$currency] = ($spent[$currency] ?? 0) + $amount;
            }
            foreach ($owed as $currency => $amount) {
                $outstanding[$currency] = ($outstanding[$currency] ?? 0) + $amount;
            }
            $mine = $ledger['members']->firstWhere('user_id', $request->user()->id)?->id;
            $rows[$trip->id] = [
                'state' => $state,
                'tripmates' => $ledger['members']->whereNotIn('status', TripExpenseMember::GONE)->count(),
                'totals' => $ledger['totals'],
                'outstanding' => $owed,
                'own' => array_filter(array_map(fn ($amounts) => $amounts[$mine] ?? 0, $ledger['balances'])),
            ];
        }

        return view('traveler.expenses.index', compact('trips', 'rows', 'activeTrips', 'spent', 'outstanding'));
    }

    /** Print-friendly expense report. The browser's Print dialog saves it as a PDF, as for itineraries. */
    public function export(Trip $trip, TripExpenses $expenses)
    {
        Gate::authorize('expenses', $trip);

        return response()->view('traveler.expenses.print', $expenses->ledger($trip) + [
            'trip' => $trip, 'categoriesConfig' => config('expenses.categories'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, Trip $trip, TripExpenses $expenses)
    {
        Gate::authorize('expenses', $trip);
        $tab = in_array($request->query('tab'), ['overview', 'expenses', 'sharing'], true) ? $request->query('tab') : 'overview';
        $ledger = $expenses->ledger($trip);
        $editing = $request->filled('edit') ? ExpenseRecord::where('trip_id', $trip->id)->findOrFail($request->integer('edit')) : null;
        if ($editing) {
            abort_unless($request->user()->id === $trip->user_id || $editing->user_id === $request->user()->id, 403);
            $tab = 'expenses';
        }

        return view('traveler.expenses.show', $ledger + compact('trip', 'tab', 'editing') + [
            'currenciesConfig' => config('expenses.currencies'), 'categoriesConfig' => config('expenses.categories'),
            'isOwner' => $request->user()->id === $trip->user_id,
        ]);
    }

    public function store(ExpenseRequest $request, Trip $trip, TripExpenses $expenses)
    {
        $expenses->save($request->user(), $trip, $request->validated());

        return to_route('traveler.expenses.show', [$trip, 'tab' => 'expenses'])->with('status', 'Expense saved and split between the selected tripmates.');
    }

    public function update(ExpenseRequest $request, Trip $trip, ExpenseRecord $expense, TripExpenses $expenses)
    {
        abort_unless($expense->trip_id === $trip->id, 404);
        $expenses->save($request->user(), $trip, $request->validated(), $expense);

        return to_route('traveler.expenses.show', [$trip, 'tab' => 'expenses'])->with('status', 'Expense updated. Balances have been recalculated.');
    }

    public function destroy(Request $request, Trip $trip, ExpenseRecord $expense)
    {
        Gate::authorize('expenses', $trip);
        abort_unless($expense->trip_id === $trip->id, 404);
        abort_unless($request->user()->id === $trip->user_id || $expense->user_id === $request->user()->id, 403);
        DB::transaction(function () use ($trip, $expense) {
            $locked = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('expenses', $locked);
            $expense->delete();
        });

        return to_route('traveler.expenses.show', [$trip, 'tab' => 'expenses'])->with('status', 'Expense removed.')->with('undo_expense', $expense->id);
    }

    public function restore(Request $request, Trip $trip, int $expense)
    {
        Gate::authorize('expenses', $trip);
        $record = ExpenseRecord::onlyTrashed()->where('trip_id', $trip->id)->findOrFail($expense);
        abort_unless($request->user()->id === $trip->user_id || $record->user_id === $request->user()->id, 403);
        DB::transaction(function () use ($trip, $record) {
            $locked = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('expenses', $locked);
            $record->restore();
        });

        return to_route('traveler.expenses.show', [$trip, 'tab' => 'expenses'])->with('status', 'Expense restored.');
    }

    public function budget(Request $request, Trip $trip)
    {
        Gate::authorize('manageExpenses', $trip);
        $data = $request->validate(['currency' => ['required', Rule::in(array_keys(config('expenses.currencies')))],
            'amount' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/D']]);
        $amount = ExpenseMoney::minor($data['amount'], $data['currency']);
        DB::transaction(function () use ($trip, $data, $amount) {
            Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            DB::table('trip_expense_budgets')->updateOrInsert(['trip_id' => $trip->id, 'currency' => $data['currency']], [
                'amount' => ExpenseMoney::decimal($amount, $data['currency']), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return to_route('traveler.expenses.show', $trip)->with('status', 'Expense budget saved.');
    }

    public function settlement(Request $request, Trip $trip, TripExpenses $expenses)
    {
        Gate::authorize('expenses', $trip);
        $data = $request->validate([
            'from_member_id' => ['required', 'integer'], 'to_member_id' => ['required', 'integer', 'different:from_member_id'],
            'currency' => ['required', Rule::in(array_keys(config('expenses.currencies')))],
            'amount' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/D'],
            'paid_on' => ['required', 'date_format:Y-m-d'], 'request_key' => ['required', 'uuid'],
        ]);
        DB::transaction(function () use ($request, $trip, $expenses, $data) {
            $trip = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('expenses', $trip);
            $from = $trip->expenseMembers()->findOrFail($data['from_member_id']);
            $trip->expenseMembers()->findOrFail($data['to_member_id']);
            abort_unless($request->user()->id === $trip->user_id || $from->user_id === $request->user()->id, 403);
            if (DB::table('expense_settlements')->where('trip_id', $trip->id)->where('request_key', $data['request_key'])->exists()) {
                return;
            }
            $amount = ExpenseMoney::minor($data['amount'], $data['currency']);
            $balances = $expenses->ledger($trip)['balances'][$data['currency']] ?? [];
            $limit = min(-($balances[$from->id] ?? 0), $balances[$data['to_member_id']] ?? 0);
            if ($amount <= 0 || $amount > $limit) {
                throw ValidationException::withMessages(['amount' => 'The payment must be positive and no larger than the outstanding balance. Reload to see current balances.']);
            }
            DB::table('expense_settlements')->insert($data + ['trip_id' => $trip->id, 'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        });

        return to_route('traveler.expenses.show', [$trip, 'tab' => 'sharing'])->with('status', 'Payment recorded.');
    }
}
