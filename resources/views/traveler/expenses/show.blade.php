@extends('layouts.traveler')
@section('title', $trip->title.' — Expenses')
@section('content')
@php
    $money = fn ($amount, $currency) => \App\Services\Expenses\ExpenseMoney::display($amount, $currency);
    $decimal = fn ($amount, $currency) => \App\Services\Expenses\ExpenseMoney::decimal($amount, $currency);
    $today = now($trip->timezone ?: 'Asia/Kathmandu')->format('Y-m-d');
    $activeMembers = $members->whereIn('status', ['pending', 'accepted']);
    $budgetCurrency = old('currency', $trip->budget_currency);
    $budgetAmounts = collect($budgets)->map(fn ($amount, $currency) => $decimal($amount, $currency))->all();
@endphp
<header class="workspace-welcome"><div><a class="text-link" href="{{ route('traveler.expenses.index') }}">← All trip expenses</a><h1>{{ $trip->title }}</h1><p>{{ $trip->start_date->format('M j') }} – {{ $trip->end_date->format('M j, Y') }} · {{ $isOwner ? 'Your budget & shared expenses' : 'Shared trip expenses' }}</p></div>@if($isOwner)<a class="button button-outline" href="{{ route('traveler.trips.show', $trip) }}">Trip overview</a>@endif</header>
@if(session('status'))<div class="notice notice-success" role="status">{{ session('status') }}@if(session('undo_expense'))<form class="expense-inline-form" method="POST" action="{{ route('traveler.expenses.restore', [$trip, session('undo_expense')]) }}">@csrf<button class="text-link" type="submit">Undo removal</button></form>@endif</div>@endif
@if($errors->any())<div class="notice notice-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<nav class="expense-tabs" aria-label="Expense sections">
    @foreach(['overview' => 'Budget & estimates', 'expenses' => 'Expenses', 'sharing' => 'Tripmates & balances'] as $key => $label)
        <a href="{{ route('traveler.expenses.show', [$trip, 'tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>

@if($tab === 'overview')
    <div class="expense-summary-grid">
        @foreach($currencies as $currency)
            @php($spent = $totals[$currency] ?? 0)
            <section class="expense-card"><span class="trip-status">{{ $currency }} budget</span><div class="expense-metrics"><div><small>Actual spending</small><strong>{{ $money($spent, $currency) }}</strong></div><div><small>Budget</small><strong>{{ isset($budgets[$currency]) ? $money($budgets[$currency], $currency) : 'Not set' }}</strong></div></div>
                @if(isset($budgets[$currency]))
                    @php($remaining = $budgets[$currency] - $spent)
                    <div class="expense-budget-track" role="meter" aria-label="{{ $currency }} budget used" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $budgets[$currency] > 0 ? min(100, round($spent / $budgets[$currency] * 100)) : ($spent ? 100 : 0) }}"><span style="width:{{ $budgets[$currency] > 0 ? min(100, round($spent / $budgets[$currency] * 100)) : ($spent ? 100 : 0) }}%"></span></div>
                    <p @class(['expense-over-budget' => $remaining < 0])>{{ $money(abs($remaining), $currency) }} {{ $remaining < 0 ? 'over budget' : 'remaining' }}</p>
                @endif
                <p class="field-hint">Itinerary estimate: {{ isset($estimated[$currency]) ? $money($estimated[$currency], $currency) : 'Not available' }}</p>
            </section>
        @endforeach
    </div>
    <div class="expense-two-column">
        <section class="expense-card"><h2>Trip expense budget</h2><p class="field-hint">Your trip’s original budget is shown by default. Set a spending budget for each currency here without changing the saved itinerary.</p>
            @if($isOwner)
                <form method="POST" action="{{ route('traveler.expenses.budget', $trip) }}" class="expense-compact-form" data-expense-budget="{{ json_encode($budgetAmounts) }}">@csrf @method('PUT')
                    <div class="expense-input-row"><div class="form-field"><label for="budget-currency">Currency</label><select id="budget-currency" name="currency">@foreach($currenciesConfig as $code => $info)<option value="{{ $code }}" @selected($budgetCurrency === $code)>{{ $code }} — {{ $info['name'] }}</option>@endforeach</select></div><div class="form-field"><label for="budget-amount">Budget amount</label><input id="budget-amount" name="amount" type="number" min="0" max="999999999" step="any" value="{{ old('amount', $budgetAmounts[$budgetCurrency] ?? '') }}" required></div></div>
                    <button type="submit" class="button button-primary">Save budget</button>
                </form>
            @else<p>Only the trip owner can change budgets.</p>@endif
            <p class="expense-note">Currencies are tracked separately. No automatic exchange-rate conversion.</p>
        </section>
        <section class="expense-card"><h2>Spending by category</h2>@forelse($categories as $currency => $rows)<h3>{{ $currency }}</h3><dl class="expense-category-list">@foreach($rows as $category => $amount)<div><dt>{{ $categoriesConfig[$category] ?? ucfirst($category) }}</dt><dd>{{ $money($amount, $currency) }}</dd></div>@endforeach</dl>@empty<p class="quiet-empty">Add an expense to see where your budget goes.</p>@endforelse</section>
    </div>
    <section class="expense-card"><div class="expense-card-heading"><div><h2>Trip expense estimates</h2><p class="field-hint">{{ $version ? ($version->status === 'active' ? 'Active itinerary' : 'Latest saved proposal').' · version '.$version->version_number : 'Generate an itinerary to see available cost estimates.' }}</p></div><a class="button button-outline" href="{{ route('traveler.expenses.show', [$trip, 'tab' => 'expenses']) }}">Add actual expense</a></div>
        @if($estimates->isNotEmpty())<p class="expense-note">These are planning estimates, not actual spending. Unpriced items and personal spending may not be included.</p><div class="expense-table-wrap"><table class="expense-table"><thead><tr><th>Description</th><th>Category</th><th>Estimate</th><th>Evidence</th></tr></thead><tbody>@foreach($estimates as $estimate)<tr><td>{{ $estimate->description }}</td><td>{{ ucfirst(str_replace('_', ' ', $estimate->category)) }}</td><td>{{ $estimate->currency }} {{ number_format((float) $estimate->total_cost, 2) }}</td><td>{{ $estimate->is_assumption ? 'Assumed' : 'Sourced estimate' }}<small>{{ $estimate->estimate_source }}</small></td></tr>@endforeach</tbody></table></div>@endif
    </section>
@elseif($tab === 'expenses')
    <div class="expense-record-layout">
        <section class="expense-card expense-entry-card"><h2>{{ $editing ? 'Edit expense' : 'Add an expense' }}</h2><p class="field-hint">Choose who paid and who shares the cost. Splits are equal, with any rounding remainder allocated by participant order.</p>
            <form method="POST" action="{{ $editing ? route('traveler.expenses.update', [$trip, $editing]) : route('traveler.expenses.store', $trip) }}" class="expense-compact-form">@csrf
                @if($editing) @method('PATCH')<input type="hidden" name="revision" value="{{ old('revision', $editing->revision) }}">@else<input type="hidden" name="request_key" value="{{ old('request_key', (string) Illuminate\Support\Str::uuid()) }}">@endif
                <div class="form-field"><label for="expense-description">What was it for?</label><input id="expense-description" name="description" maxlength="255" placeholder="Dinner, hotel, taxi…" value="{{ old('description', $editing?->description) }}" required></div>
                <div class="expense-input-row"><div class="form-field"><label for="expense-amount">Amount</label><input id="expense-amount" type="number" name="amount" min="0.01" step="any" max="999999999" value="{{ old('amount', $editing?->amount) }}" required></div><div class="form-field"><label for="expense-currency">Currency</label><select id="expense-currency" name="currency">@foreach($currenciesConfig as $code => $info)<option value="{{ $code }}" @selected(old('currency', $editing?->currency ?? $trip->budget_currency) === $code)>{{ $code }} — {{ $info['name'] }}</option>@endforeach</select></div></div>
                <div class="expense-input-row"><div class="form-field"><label for="expense-date">Date</label><input id="expense-date" type="date" name="expense_date" value="{{ old('expense_date', $editing?->expense_date?->format('Y-m-d') ?? $today) }}" required></div><div class="form-field"><label for="expense-category">Category</label><select id="expense-category" name="category">@foreach($categoriesConfig as $key => $label)<option value="{{ $key }}" @selected(old('category', $editing?->category ?? 'food') === $key)>{{ $label }}</option>@endforeach</select></div></div>
                <div class="form-field"><label for="expense-payer">Paid by</label><select id="expense-payer" name="paid_by_member_id">@foreach($activeMembers as $member)<option value="{{ $member->id }}" @selected((int) old('paid_by_member_id', $editing?->paid_by_member_id ?? $owner->id) === $member->id)>{{ $member->name }}{{ $member->user_id === auth()->id() ? ' (you)' : '' }}</option>@endforeach</select></div>
                <fieldset><legend>Split equally between</legend><div class="expense-member-options">@foreach($activeMembers as $member)<label><input type="checkbox" name="split_members[]" value="{{ $member->id }}" @checked(in_array((string) $member->id, array_map('strval', old('split_members', $editing?->split_details ? array_column($editing->split_details, 'member_id') : $activeMembers->keys()->all())), true))><span>{{ $member->name }}</span></label>@endforeach</div></fieldset>
                <div class="expense-actions"><button class="button button-primary" type="submit">{{ $editing ? 'Save expense' : 'Add expense' }}</button>@if($editing)<a class="text-link" href="{{ route('traveler.expenses.show', [$trip, 'tab' => 'expenses']) }}">Cancel</a>@endif</div>
            </form>
        </section>
        <section class="expense-card"><div class="expense-card-heading"><h2>Actual expenses</h2><span class="trip-status">{{ $records->count() }} records</span></div>
            @forelse($records as $expense)
                <article class="expense-record"><div class="expense-card-heading"><h3>{{ $expense->description }}</h3><strong>{{ $expense->currency }} {{ number_format((float) $expense->amount, $currenciesConfig[$expense->currency]['digits'] ?? 2) }}</strong></div><p class="field-hint">{{ $expense->expense_date->format('M j, Y') }} · {{ $categoriesConfig[$expense->category] ?? $expense->category }} · Paid by {{ $members->get($expense->paid_by_member_id ?? $owner->id)?->name ?? 'Former tripmate' }}</p><div class="expense-share-chips">@foreach($expense->split_details ?? [] as $share)<span>{{ $members->get($share['member_id'])?->name ?? 'Former tripmate' }}: {{ $money($share['amount_minor'], $expense->currency) }}</span>@endforeach</div>
                    @if($isOwner || $expense->user_id === auth()->id())<div class="expense-actions"><a class="text-link" href="{{ route('traveler.expenses.show', [$trip, 'tab' => 'expenses', 'edit' => $expense->id]) }}">Edit</a><form method="POST" action="{{ route('traveler.expenses.destroy', [$trip, $expense]) }}">@csrf @method('DELETE')<button class="text-link" type="submit">Remove</button></form></div>@endif
                </article>
            @empty<p class="quiet-empty">No expenses recorded yet. Add your first expense using the form.</p>@endforelse
        </section>
    </div>
@else
    <div class="expense-two-column">
        <section class="expense-card"><h2>Tripmates</h2><p class="field-hint">Share the invitation link directly with each person. They must sign in using the invited email. Invitation links expire after 7 days; open this page to get a fresh link.</p>
            @foreach($members as $member)<article class="expense-member"><div><strong>{{ $member->name }}{{ $member->user_id === $trip->user_id ? ' · Owner' : '' }}</strong><small>{{ $member->email }} · {{ ucfirst($member->status) }}</small></div>
                @if($isOwner && $member->status === 'pending')<details><summary class="text-link">Invitation link</summary><input class="expense-invite-link" type="text" readonly aria-label="Invitation link for {{ $member->name }}" value="{{ Illuminate\Support\Facades\URL::temporarySignedRoute('traveler.expenses.invitation', now()->addDays(7), ['member' => $member->id]) }}"><small>Select and copy this link to share it. Emails are not sent automatically.</small></details>@endif
                @if($isOwner && $member->user_id !== $trip->user_id && $member->status !== 'revoked')<form method="POST" action="{{ route('traveler.expenses.members.destroy', [$trip, $member]) }}">@csrf @method('DELETE')<button type="submit" class="text-link">Remove access</button></form>@endif
            </article>@endforeach
            @if($isOwner)<h3>Add a tripmate</h3><form method="POST" action="{{ route('traveler.expenses.members.store', $trip) }}" class="expense-compact-form">@csrf<div class="expense-input-row"><div class="form-field"><label for="member-name">Name</label><input id="member-name" name="name" maxlength="120" value="{{ old('name') }}" required></div><div class="form-field"><label for="member-email">Email address</label><input id="member-email" name="email" type="email" maxlength="190" value="{{ old('email') }}" required></div></div><button type="submit" class="button button-primary">Add tripmate</button></form>@endif
        </section>
        <section class="expense-card"><h2>Who owes what?</h2><p class="field-hint">Balances are calculated separately for each currency. Positive means money to receive; negative means money owed.</p>
            @forelse($balances as $currency => $rows)<h3>{{ $currency }}</h3><dl class="expense-category-list">@foreach($rows as $memberId => $amount)<div><dt>{{ $members->get($memberId)?->name ?? 'Former tripmate' }}</dt><dd @class(['expense-over-budget' => $amount < 0])>{{ $amount > 0 ? '+' : '' }}{{ $money($amount, $currency) }}</dd></div>@endforeach</dl>@empty<p class="quiet-empty">Balances appear after you record a shared expense.</p>@endforelse
            @if($suggestions)<h3>Suggested reimbursements</h3>@foreach($suggestions as $suggestion)<article class="expense-record"><p><strong>{{ $members->get($suggestion['from'])?->name }}</strong> pays <strong>{{ $members->get($suggestion['to'])?->name }}</strong></p><p>{{ $money($suggestion['amount'], $suggestion['currency']) }}</p>
                @if($isOwner || $members->get($suggestion['from'])?->user_id === auth()->id())<form method="POST" class="expense-settlement-form" action="{{ route('traveler.expenses.settlement', $trip) }}">@csrf<input type="hidden" name="from_member_id" value="{{ $suggestion['from'] }}"><input type="hidden" name="to_member_id" value="{{ $suggestion['to'] }}"><input type="hidden" name="currency" value="{{ $suggestion['currency'] }}"><input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}"><label>Amount paid<input name="amount" type="number" min="0.01" step="any" value="{{ $decimal($suggestion['amount'], $suggestion['currency']) }}" required></label><label>Payment date<input name="paid_on" type="date" value="{{ $today }}" required></label><button type="submit" class="button button-outline button-small">Record payment</button></form>@endif
            </article>@endforeach<p class="expense-note">Record payments after you settle outside the app. No money is transferred here.</p>@else<p class="field-hint">No reimbursements outstanding.</p>@endif
            @if($settlements->isNotEmpty())
                <h3>Recorded reimbursements</h3>
                @foreach($settlements as $payment)
                    <p class="expense-payment-history">{{ $members->get($payment->from_member_id)?->name }} → {{ $members->get($payment->to_member_id)?->name }} · {{ $payment->currency }} {{ number_format((float) $payment->amount, $currenciesConfig[$payment->currency]['digits'] ?? 2) }}<small>{{ $payment->paid_on }}</small></p>
                @endforeach
            @endif
        </section>
    </div>
@endif

@endsection
