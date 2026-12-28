<?php

namespace App\Services\Expenses;

use App\Models\ExpenseRecord;
use App\Models\Trip;
use App\Models\TripExpenseMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class TripExpenses
{
    public function ledger(Trip $trip): array
    {
        $trip->loadMissing('user');
        $members = $trip->expenseMembers()->orderBy('id')->get();
        $owner = $members->firstWhere('user_id', $trip->user_id);
        if (! $owner) {
            $owner = new TripExpenseMember(['user_id' => $trip->user_id, 'name' => $trip->user->name, 'email' => $trip->user->email, 'status' => 'accepted']);
            $owner->id = 0;
            $members->prepend($owner);
        }
        $members = $members->keyBy('id');
        $records = ExpenseRecord::where('trip_id', $trip->id)->orderByDesc('expense_date')->orderByDesc('id')->get();
        $settlements = DB::table('expense_settlements')->where('trip_id', $trip->id)->orderByDesc('id')->get();
        $totals = $balances = $categories = [];
        foreach ($records as $expense) {
            $currency = $expense->currency;
            $amount = ExpenseMoney::minor($expense->amount, $currency);
            $payer = $expense->paid_by_member_id ?? $owner->id;
            $totals[$currency] = ($totals[$currency] ?? 0) + $amount;
            $categories[$currency][$expense->category] = ($categories[$currency][$expense->category] ?? 0) + $amount;
            $balances[$currency][$payer] = ($balances[$currency][$payer] ?? 0) + $amount;
            foreach ($expense->split_details ?? [['member_id' => $payer, 'amount_minor' => $amount]] as $share) {
                $id = $share['member_id'];
                $balances[$currency][$id] = ($balances[$currency][$id] ?? 0) - $share['amount_minor'];
            }
        }
        foreach ($settlements as $payment) {
            $amount = ExpenseMoney::minor($payment->amount, $payment->currency);
            $balances[$payment->currency][$payment->from_member_id] = ($balances[$payment->currency][$payment->from_member_id] ?? 0) + $amount;
            $balances[$payment->currency][$payment->to_member_id] = ($balances[$payment->currency][$payment->to_member_id] ?? 0) - $amount;
        }
        $budgets = DB::table('trip_expense_budgets')->where('trip_id', $trip->id)->get()->mapWithKeys(fn ($budget) => [$budget->currency => ExpenseMoney::minor($budget->amount, $budget->currency)])->all();
        if ($trip->budget_amount !== null && ! array_key_exists($trip->budget_currency, $budgets)) {
            $budgets[$trip->budget_currency] = ExpenseMoney::minor($trip->budget_amount, $trip->budget_currency);
        }
        $version = DB::table('itinerary_versions')->where('trip_id', $trip->id)->whereIn('status', ['active', 'draft'])
            ->orderByRaw("CASE status WHEN 'active' THEN 0 ELSE 1 END")->orderByDesc('id')->first();
        $estimates = $version ? DB::table('expense_estimates')->where('itinerary_version_id', $version->id)->orderBy('id')->get() : collect();
        $estimated = [];
        foreach ($estimates as $estimate) {
            $estimated[$estimate->currency] = ($estimated[$estimate->currency] ?? 0) + ExpenseMoney::minor($estimate->total_cost, $estimate->currency);
        }
        $currencies = array_values(array_unique([$trip->budget_currency, ...array_keys($totals), ...array_keys($budgets), ...array_keys($estimated), ...array_keys($balances)]));
        $suggestions = [];
        foreach ($balances as $currency => $amounts) {
            $debtors = array_filter($amounts, fn ($amount) => $amount < 0);
            $creditors = array_filter($amounts, fn ($amount) => $amount > 0);
            ksort($debtors);
            ksort($creditors);
            foreach ($debtors as $from => $owed) {
                foreach ($creditors as $to => &$credit) {
                    $amount = min(-$owed, $credit);
                    if ($amount <= 0) {
                        continue;
                    }
                    $suggestions[] = ['from' => $from, 'to' => $to, 'amount' => $amount, 'currency' => $currency];
                    $owed += $amount;
                    $credit -= $amount;
                }
                unset($credit);
            }
        }

        return compact('members', 'owner', 'records', 'settlements', 'totals', 'balances', 'categories', 'budgets', 'version', 'estimates', 'estimated', 'currencies', 'suggestions');
    }

    /** Money still to be reimbursed in each currency: the sum of what creditors are owed. */
    public function outstanding(array $balances): array
    {
        return array_filter(array_map(fn ($amounts) => array_sum(array_filter($amounts, fn ($amount) => $amount > 0)), $balances));
    }

    public function owner(Trip $trip): TripExpenseMember
    {
        $trip->loadMissing('user');

        return TripExpenseMember::firstOrCreate(['trip_id' => $trip->id, 'user_id' => $trip->user_id],
            ['name' => $trip->user->name, 'email' => mb_strtolower($trip->user->email), 'status' => 'accepted']);
    }

    public function save(User $actor, Trip $trip, array $data, ?ExpenseRecord $record = null): ExpenseRecord
    {
        return DB::transaction(function () use ($actor, $trip, $data, $record) {
            $trip = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('expenses', $trip);
            if ($record) {
                abort_unless($record->trip_id === $trip->id && ($actor->id === $trip->user_id || $actor->id === $record->user_id), 403);
                $record = ExpenseRecord::whereKey($record->id)->lockForUpdate()->firstOrFail();
                abort_unless($record->revision === (int) ($data['revision'] ?? 0), 409, 'This expense changed. Reload before editing again.');
            } elseif ($existing = ExpenseRecord::withTrashed()->where('trip_id', $trip->id)->where('request_key', $data['request_key'])->first()) {
                abort_unless($existing->user_id === $actor->id, 409);

                return $existing;
            }
            $owner = $this->owner($trip);
            $allowed = $trip->expenseMembers()->whereIn('status', ['accepted', 'pending'])->pluck('id')->map(fn ($id) => (int) $id)->all();
            $payer = (int) $data['paid_by_member_id'] ?: $owner->id;
            $ids = array_map(fn ($id) => (int) $id ?: $owner->id, $data['split_members']);
            $ids = array_values(array_unique($ids));
            sort($ids);
            if (! in_array($payer, $allowed, true) || array_diff($ids, $allowed)) {
                throw ValidationException::withMessages(['split_members' => 'Choose only current tripmates from this trip.']);
            }
            $minor = ExpenseMoney::minor($data['amount'], $data['currency']);
            if ($minor <= 0) {
                throw ValidationException::withMessages(['amount' => 'Enter an amount greater than zero.']);
            }
            $shares = [];
            foreach ($ids as $index => $id) {
                $shares[] = ['member_id' => $id, 'amount_minor' => intdiv($minor, count($ids)) + ($index < $minor % count($ids) ? 1 : 0)];
            }
            $fields = collect($data)->only(['expense_date', 'category', 'description', 'currency'])->all() + [
                'amount' => ExpenseMoney::decimal($minor, $data['currency']), 'paid_by_member_id' => $payer,
                'split_details' => $shares,
            ];
            if ($record) {
                $record->update($fields + ['revision' => $record->revision + 1]);
            } else {
                $record = ExpenseRecord::create($fields + ['trip_id' => $trip->id, 'user_id' => $actor->id, 'request_key' => $data['request_key']]);
            }

            return $record;
        });
    }
}
