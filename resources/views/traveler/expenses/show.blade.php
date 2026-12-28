@extends('layouts.traveler')
@section('title', $trip->title.' — Expenses')
@section('content')
@php
    $money = fn ($amount, $currency) => \App\Services\Expenses\ExpenseMoney::display($amount, $currency);
    $decimal = fn ($amount, $currency) => \App\Services\Expenses\ExpenseMoney::decimal($amount, $currency);
    $minor = fn ($value, $currency) => \App\Services\Expenses\ExpenseMoney::minor($value, $currency);
    $today = now($trip->timezone ?: 'Asia/Kathmandu')->format('Y-m-d');
    $activeMembers = $members->whereIn('status', ['pending', 'accepted']);
    $currentMembers = $members->where('status', '!=', 'revoked');
    $memberName = fn ($id) => $members->get($id)?->name ?? 'Former tripmate';
    $initial = fn ($name) => mb_strtoupper(mb_substr(trim($name), 0, 1));
    $outstanding = app(\App\Services\Expenses\TripExpenses::class)->outstanding($balances);
    $budgetCurrency = old('currency', $trip->budget_currency);
    $budgetAmounts = collect($budgets)->map(fn ($amount, $currency) => $decimal($amount, $currency))->all();
    $currencyDigits = collect($currenciesConfig)->map(fn ($info) => $info['digits'])->all();
    $state = $trip->state();
    // A failed or edited expense form opens again; so does the section a link or a failed form points at.
    $openForm = $editing || old('description') !== null;
    $openBudget = request()->query('tab') === 'overview';
    $splitSelected = array_map('strval', old('split_members', $editing?->split_details ? array_column($editing->split_details, 'member_id') : $activeMembers->keys()->all()));
@endphp
<a class="text-link xp-back" href="{{ route('traveler.expenses.index') }}">← All trip expenses</a>
<header class="xp-header">
    <div>
        <h1>{{ $trip->title }}</h1>
        <p>{{ $trip->start_date->format('M j') }} – {{ $trip->end_date->format('M j, Y') }} <span class="xp-badge xp-badge-{{ $state }}">{{ ucfirst($state) }}</span></p>
    </div>
    <div class="xp-header-actions">
        @if($isOwner)<a class="text-link" href="{{ route('traveler.trips.show', $trip) }}">Trip overview</a>@endif
        <a class="button button-outline" href="{{ route('traveler.expenses.export', $trip) }}" target="_blank" rel="noopener">Export PDF</a>
        @if($editing)
            <a class="button button-primary" href="{{ route('traveler.expenses.show', $trip) }}">Add expense</a>
        @else
            <button type="button" class="button button-primary" data-dialog-open="expense-dialog">Add expense</button>
        @endif
    </div>
</header>
@if(session('status'))<div class="notice notice-success" role="status">{{ session('status') }}@if(session('undo_expense'))<form class="xp-inline" method="POST" action="{{ route('traveler.expenses.restore', [$trip, session('undo_expense')]) }}">@csrf<button class="text-link" type="submit">Undo removal</button></form>@endif</div>@endif
@if($errors->any())<div class="notice notice-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

<dl class="xp-summary">
    <div><dt>Total spent</dt><dd>@forelse($totals as $currency => $amount)<span>{{ $money($amount, $currency) }}</span>@empty<span>{{ $money(0, $trip->budget_currency) }}</span>@endforelse</dd></div>
    <div><dt>Expenses</dt><dd>{{ $records->count() }}</dd></div>
    <div><dt>Tripmates</dt><dd>{{ $currentMembers->count() }}</dd></div>
    <div><dt>Outstanding</dt><dd>@forelse($outstanding as $currency => $amount)<span class="xp-owes">{{ $money($amount, $currency) }}</span>@empty<span>{{ $records->isEmpty() ? '—' : 'All settled' }}</span>@endforelse</dd></div>
</dl>

<div class="xp-workspace">
    <div class="xp-main">
    <section class="xp-panel xp-ledger" aria-labelledby="ledger-heading">
        <div class="xp-panel-head"><h2 id="ledger-heading">Shared expenses</h2></div>
        @if($records->isEmpty())
            <p class="xp-empty">No expenses yet.</p>
        @else
            <div class="xp-scroll">
                <table class="xp-table">
                    <thead><tr><th>Date</th><th>Title</th><th>Category</th><th>Paid by</th><th>Shared by</th><th class="num">Amount</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                    @foreach($records as $expense)
                        @php
                            $shares = $expense->split_details ?? [];
                            $payer = $memberName($expense->paid_by_member_id ?? $owner->id);
                            $amount = $money($minor($expense->amount, $expense->currency), $expense->currency);
                        @endphp
                        <tr>
                            <td class="xp-nowrap" data-label="Date" title="{{ $expense->expense_date->format('M j, Y') }}">{{ $expense->expense_date->format('M j') }}</td>
                            <td class="xp-primary">
                                <details class="xp-split">
                                    <summary>{{ $expense->description }}</summary>
                                    <ul aria-label="Split for {{ $expense->description }}">
                                        @forelse($shares as $share)<li><span>{{ $memberName($share['member_id']) }}</span><span>{{ $money($share['amount_minor'], $expense->currency) }}</span></li>@empty<li><span>{{ $payer }}</span><span>{{ $amount }}</span></li>@endforelse
                                    </ul>
                                </details>
                            </td>
                            <td data-label="Category"><span class="xp-badge">{{ $categoriesConfig[$expense->category] ?? ucfirst($expense->category) }}</span></td>
                            <td data-label="Paid by"><span class="xp-person"><span class="xp-avatar" aria-hidden="true">{{ $initial($payer) }}</span><strong>{{ $payer }}</strong></span></td>
                            <td data-label="Shared by">
                                @if(count($shares) > 1)
                                    <span class="xp-avatars" title="{{ collect($shares)->map(fn ($share) => $memberName($share['member_id']))->implode(', ') }}">@foreach(array_slice($shares, 0, 4) as $share)<span class="xp-avatar" aria-hidden="true">{{ $initial($memberName($share['member_id'])) }}</span>@endforeach<span class="xp-muted">{{ count($shares) }} people</span></span>
                                @else
                                    <span class="xp-muted">{{ $shares ? $memberName($shares[0]['member_id']) : $payer }}</span>
                                @endif
                            </td>
                            <td class="num xp-amount" data-label="Amount">{{ $amount }}</td>
                            <td class="xp-action">
                                @if($isOwner || $expense->user_id === auth()->id())
                                    <a class="text-link" href="{{ route('traveler.expenses.show', [$trip, 'tab' => 'expenses', 'edit' => $expense->id]) }}" aria-label="Edit {{ $expense->description }}">Edit</a>
                                    <form method="POST" action="{{ route('traveler.expenses.destroy', [$trip, $expense]) }}">@csrf @method('DELETE')<button class="text-link xp-danger" type="submit" aria-label="Remove {{ $expense->description }}">Remove</button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <details class="xp-panel xp-section" id="tripmates" open>
        <summary><h2>Tripmates</h2><span class="xp-muted">{{ $currentMembers->count() }}</span></summary>
        <table class="xp-table">
            <thead><tr><th>Name</th><th>Email</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
            @foreach($members as $member)
                <tr>
                    <td class="xp-primary"><span class="xp-person"><span class="xp-avatar" aria-hidden="true">{{ $initial($member->name) }}</span><strong>{{ $member->name }}</strong></span></td>
                    <td class="xp-break" data-label="Email">{{ $member->email }}</td>
                    <td data-label="Status"><span class="xp-badge">{{ $member->user_id === $trip->user_id ? 'Owner' : ($member->status === 'revoked' ? 'Removed' : ucfirst($member->status)) }}</span></td>
                    <td class="xp-action">
                        @if($isOwner && $member->status === 'pending')
                            <details><summary class="text-link">Invitation link</summary><input class="xp-invite" type="text" readonly aria-label="Invitation link for {{ $member->name }}" value="{{ Illuminate\Support\Facades\URL::temporarySignedRoute('traveler.expenses.invitation', now()->addDays(7), ['member' => $member->id]) }}"><small>Copy and send it yourself. Valid 7 days.</small></details>
                        @endif
                        @if($isOwner && $member->user_id !== $trip->user_id && $member->status !== 'revoked')
                            <form method="POST" action="{{ route('traveler.expenses.members.destroy', [$trip, $member]) }}">@csrf @method('DELETE')<button type="submit" class="text-link xp-danger">Remove access</button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if($isOwner)
            <form method="POST" action="{{ route('traveler.expenses.members.store', $trip) }}" class="xp-row-form">@csrf
                <div class="form-field"><label for="member-name">Name</label><input id="member-name" name="name" maxlength="120" value="{{ old('name') }}" required></div>
                <div class="form-field"><label for="member-email">Email</label><input id="member-email" name="email" type="email" maxlength="190" value="{{ old('email') }}" required></div>
                <button type="submit" class="button button-primary">Add tripmate</button>
            </form>
        @endif
    </details>

    <details class="xp-panel xp-section" id="budget" @if($openBudget) open @endif>
        <summary><h2>Budget &amp; estimates</h2></summary>
        <table class="xp-table">
            <thead><tr><th>Currency</th><th class="num">Spent</th><th class="num">Budget</th><th class="num">Remaining</th><th class="num">Itinerary estimate</th></tr></thead>
            <tbody>
            @foreach($currencies as $currency)
                @php($remaining = isset($budgets[$currency]) ? $budgets[$currency] - ($totals[$currency] ?? 0) : null)
                <tr>
                    <td class="xp-primary"><strong>{{ $currency }}</strong></td>
                    <td class="num" data-label="Spent">{{ $money($totals[$currency] ?? 0, $currency) }}</td>
                    <td class="num" data-label="Budget">{{ isset($budgets[$currency]) ? $money($budgets[$currency], $currency) : 'Not set' }}</td>
                    <td class="num" data-label="Remaining">@if($remaining === null)—@else<span @class(['xp-owes' => $remaining < 0])>{{ $money(abs($remaining), $currency) }}{{ $remaining < 0 ? ' over' : '' }}</span>@endif</td>
                    <td class="num" data-label="Itinerary estimate">{{ isset($estimated[$currency]) ? $money($estimated[$currency], $currency) : '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if($isOwner)
            <form method="POST" action="{{ route('traveler.expenses.budget', $trip) }}" class="xp-row-form" data-expense-budget="{{ json_encode($budgetAmounts) }}">@csrf @method('PUT')
                <div class="form-field"><label for="budget-currency">Currency</label><select id="budget-currency" name="currency">@foreach($currenciesConfig as $code => $info)<option value="{{ $code }}" @selected($budgetCurrency === $code)>{{ $code }} — {{ $info['name'] }}</option>@endforeach</select></div>
                <div class="form-field"><label for="budget-amount">Budget amount</label><input id="budget-amount" name="amount" type="number" min="0" max="999999999" step="any" value="{{ $openForm ? ($budgetAmounts[$budgetCurrency] ?? '') : old('amount', $budgetAmounts[$budgetCurrency] ?? '') }}" required></div>
                <button type="submit" class="button button-outline">Save budget</button>
            </form>
        @endif
        <div class="xp-budget-detail">
            <div>
                <h3>By category</h3>
                @forelse($categories as $currency => $rows)
                    <dl class="xp-categories">@foreach($rows as $category => $amount)<div><dt>{{ $categoriesConfig[$category] ?? ucfirst($category) }}</dt><dd>{{ $money($amount, $currency) }}</dd></div>@endforeach</dl>
                @empty<p class="xp-muted xp-small">No spending yet.</p>@endforelse
            </div>
            <div>
                <h3>Estimates{{ $version ? ' · '.($version->status === 'active' ? 'active itinerary' : 'latest proposal').', version '.$version->version_number : '' }}</h3>
                @if($estimates->isEmpty())
                    <p class="xp-muted xp-small">No estimates. Generate an itinerary to see them.</p>
                @else
                    <div class="xp-scroll xp-estimates" tabindex="0" role="region" aria-label="Cost estimates">
                        <table class="xp-table xp-estimate-table">
                            <thead><tr><th>Description</th><th>Category</th><th class="num">Estimate</th><th>Evidence</th></tr></thead>
                            <tbody>@foreach($estimates as $estimate)<tr><td class="xp-primary">{{ $estimate->description }}</td><td class="xp-nowrap" data-label="Category">{{ ucfirst(str_replace('_', ' ', $estimate->category)) }}</td><td class="num xp-nowrap" data-label="Estimate">{{ $estimate->currency }} {{ number_format((float) $estimate->total_cost, 2) }}</td><td data-label="Evidence">@if($estimate->estimate_source)<details class="xp-evidence"><summary>{{ $estimate->is_assumption ? 'Assumed' : 'Sourced' }}</summary><small>{{ $estimate->estimate_source }}</small></details>@else{{ $estimate->is_assumption ? 'Assumed' : 'Sourced' }}@endif</td></tr>@endforeach</tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </details>
    </div>

    <aside class="xp-panel xp-balances" aria-labelledby="balances-heading">
        <div class="xp-panel-head"><h2 id="balances-heading">Balances</h2>@if($records->isNotEmpty() && ! $suggestions)<span class="xp-badge xp-badge-paid">All settled</span>@endif</div>
        @if(! $balances)
            <p class="xp-empty">Nothing to settle yet.</p>
        @else
            @foreach($balances as $currency => $amounts)
                <table class="xp-net">
                    <caption>{{ $currency }}</caption>
                    <thead class="sr-only"><tr><th>Tripmate</th><th>Net balance</th></tr></thead>
                    <tbody>
                    @foreach($currentMembers->keys()->merge(array_keys(array_filter($amounts)))->unique() as $id)
                        @php($net = $amounts[$id] ?? 0)
                        <tr>
                            <th scope="row"><span class="xp-person"><span class="xp-avatar" aria-hidden="true">{{ $initial($memberName($id)) }}</span>{{ $memberName($id) }}</span></th>
                            <td class="num">
                                @if($net > 0)<strong class="xp-gets">+{{ $money($net, $currency) }}</strong><small>should receive</small>
                                @elseif($net < 0)<strong class="xp-owes">−{{ $money(-$net, $currency) }}</strong><small>owes</small>
                                @else<span class="xp-badge xp-badge-paid">Settled</span>@endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endforeach
        @endif

        @if($suggestions)
            <h3>Suggested settlements</h3>
            <ul class="xp-settlements">
                @foreach($suggestions as $suggestion)
                    <li>
                        <p><strong>{{ $memberName($suggestion['from']) }}</strong> owes <strong>{{ $memberName($suggestion['to']) }}</strong> <span class="xp-amount">{{ $money($suggestion['amount'], $suggestion['currency']) }}</span></p>
                        @if($isOwner || $members->get($suggestion['from'])?->user_id === auth()->id())
                            <details class="xp-pay">
                                <summary class="button button-outline button-small">Record payment</summary>
                                <form method="POST" action="{{ route('traveler.expenses.settlement', $trip) }}">@csrf
                                    <input type="hidden" name="from_member_id" value="{{ $suggestion['from'] }}"><input type="hidden" name="to_member_id" value="{{ $suggestion['to'] }}"><input type="hidden" name="currency" value="{{ $suggestion['currency'] }}"><input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
                                    <label>Amount<input name="amount" type="number" min="0.01" step="any" value="{{ $decimal($suggestion['amount'], $suggestion['currency']) }}" required></label>
                                    <label>Paid on<input name="paid_on" type="date" value="{{ $today }}" required></label>
                                    <button type="submit" class="button button-primary button-small">Save payment</button>
                                </form>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if($settlements->isNotEmpty())
            <h3>Recorded reimbursements</h3>
            <ul class="xp-settlements xp-history">
                @foreach($settlements as $payment)
                    <li><p><span class="xp-badge xp-badge-paid">Paid</span> {{ $memberName($payment->from_member_id) }} → {{ $memberName($payment->to_member_id) }} <span class="xp-amount">{{ $money($minor($payment->amount, $payment->currency), $payment->currency) }}</span></p><small>{{ \Carbon\CarbonImmutable::parse($payment->paid_on)->format('M j, Y') }}</small></li>
                @endforeach
            </ul>
        @endif
    </aside>
</div>

<dialog class="xp-dialog" id="expense-dialog" aria-labelledby="expense-dialog-title" @if($openForm) data-open @endif @if($editing) data-close-url="{{ route('traveler.expenses.show', $trip) }}" @endif>
    <div class="xp-panel-head">
        <h2 id="expense-dialog-title">{{ $editing ? 'Edit expense' : 'Add an expense' }}</h2>
        <button type="button" class="quiet-button" data-dialog-close aria-label="Close">✕</button>
    </div>
    @if($errors->any() && $openForm)<div class="notice notice-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ $editing ? route('traveler.expenses.update', [$trip, $editing]) : route('traveler.expenses.store', $trip) }}" class="xp-form" data-expense-split="{{ json_encode($currencyDigits) }}">@csrf
        @if($editing) @method('PATCH')<input type="hidden" name="revision" value="{{ old('revision', $editing->revision) }}">@else<input type="hidden" name="request_key" value="{{ old('request_key', (string) Illuminate\Support\Str::uuid()) }}">@endif
        <div class="form-field xp-wide"><label for="expense-description">Title</label><input id="expense-description" name="description" maxlength="255" autofocus placeholder="Dinner, hotel, taxi…" value="{{ old('description', $editing?->description) }}" required></div>
        <div class="form-field"><label for="expense-amount">Amount</label><input id="expense-amount" type="number" name="amount" min="0.01" step="any" max="999999999" value="{{ old('amount', $editing?->amount) }}" required></div>
        <div class="form-field"><label for="expense-currency">Currency</label><select id="expense-currency" name="currency">@foreach($currenciesConfig as $code => $info)<option value="{{ $code }}" @selected(old('currency', $editing?->currency ?? $trip->budget_currency) === $code)>{{ $code }} — {{ $info['name'] }}</option>@endforeach</select></div>
        <div class="form-field"><label for="expense-date">Date</label><input id="expense-date" type="date" name="expense_date" value="{{ old('expense_date', $editing?->expense_date?->format('Y-m-d') ?? $today) }}" required></div>
        <div class="form-field"><label for="expense-category">Category</label><select id="expense-category" name="category">@foreach($categoriesConfig as $key => $label)<option value="{{ $key }}" @selected(old('category', $editing?->category ?? 'food') === $key)>{{ $label }}</option>@endforeach</select></div>
        <div class="form-field xp-wide xp-payer"><label for="expense-payer">Paid by</label><select id="expense-payer" name="paid_by_member_id">@foreach($activeMembers as $member)<option value="{{ $member->id }}" @selected((int) old('paid_by_member_id', $editing?->paid_by_member_id ?? $owner->id) === $member->id)>{{ $member->name }}{{ $member->user_id === auth()->id() ? ' (you)' : '' }}</option>@endforeach</select></div>
        <fieldset class="xp-wide"><legend>Split between</legend><div class="xp-members">@foreach($activeMembers as $member)<label><input type="checkbox" name="split_members[]" value="{{ $member->id }}" @checked(in_array((string) $member->id, $splitSelected, true))><span>{{ $member->name }}</span></label>@endforeach</div></fieldset>
        <output class="xp-preview xp-wide" data-split-preview aria-live="polite"></output>
        <div class="xp-form-actions xp-wide">
            @if($editing)<a class="text-link" href="{{ route('traveler.expenses.show', $trip) }}">Cancel</a>@else<button type="button" class="text-link" data-dialog-close>Cancel</button>@endif
            <button class="button button-primary" type="submit">{{ $editing ? 'Save expense' : 'Add expense' }}</button>
        </div>
    </form>
</dialog>
@endsection
