@php
    $money = fn ($amount, $currency) => \App\Services\Expenses\ExpenseMoney::display($amount, $currency);
    $minor = fn ($value, $currency) => \App\Services\Expenses\ExpenseMoney::minor($value, $currency);
    $memberName = fn ($id) => $members->get($id)?->name ?? 'Former tripmate';
    $currentMembers = $members->whereNotIn('status', \App\Models\TripExpenseMember::GONE);
    $timezone = $trip->timezone ?: 'Asia/Kathmandu';
    $date = fn ($value) => \Carbon\CarbonImmutable::parse($value)->format('M j, Y');
    // Plain letters, digits and simple punctuation only: the title is placed inside a CSS string.
    $footerTitle = preg_replace('/[^\pL\pN .,\-]/u', '', \Illuminate\Support\Str::limit($trip->title, 60, ''));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $trip->title }} · Expenses · Smart Trip Planner</title>
    <style>
        @page {
            size: A4;
            margin: 16mm 14mm 18mm;
            @bottom-left { content: "Smart Trip Planner · {!! $footerTitle !!}"; font: 8.5pt system-ui, sans-serif; color: #5b6660; }
            @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 8.5pt system-ui, sans-serif; color: #5b6660; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; font: 10pt/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #1f2a26; background: #fff; }
        .sheet { max-width: 190mm; margin: 0 auto; padding: 18px 20px 40px; }
        .toolbar { display: flex; gap: 12px; justify-content: flex-end; margin-bottom: 14px; }
        .toolbar button, .toolbar a { font: inherit; padding: 7px 14px; border-radius: 6px; border: 1px solid #267520; background: #267520; color: #fff; cursor: pointer; text-decoration: none; }
        .toolbar a { background: #fff; color: #267520; }
        header { display: flex; justify-content: space-between; gap: 16px; align-items: flex-end; border-bottom: 3px solid #267520; padding-bottom: 8px; }
        h1 { font-size: 18pt; margin: 0; overflow-wrap: anywhere; }
        h2 { font-size: 12pt; margin: 18px 0 6px; color: #13493e; break-after: avoid; }
        p { margin: 4px 0; }
        .meta { text-align: right; font-size: 9pt; color: #5b6660; white-space: nowrap; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 5px 6px; border-bottom: 1px solid #e3e8e5; vertical-align: top; overflow-wrap: anywhere; }
        thead th { font-size: 8.5pt; color: #5b6660; border-bottom-color: #b9c9c2; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; }
        .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .split { font-size: 9pt; color: #3d4a44; }
        .muted { color: #5b6660; }
        @media screen and (max-width: 640px) { .wide { display: block; overflow-x: auto; } header { display: block; } .meta { text-align: left; } }
        @media print {
            .toolbar { display: none; }
            .sheet { padding: 0; max-width: none; }
        }
    </style>
</head>
<body>
<main class="sheet">
    <div class="toolbar">
        <a href="{{ route('traveler.expenses.show', $trip) }}">Back to expenses</a>
        <button type="button" onclick="window.print()">Print or save as PDF</button>
    </div>

    <header>
        <div>
            <h1>{{ $trip->title }}</h1>
            <p>{{ $date($trip->start_date) }} – {{ $date($trip->end_date) }}</p>
        </div>
        <div class="meta">Smart Trip Planner · Expense report<br>Exported {{ now($timezone)->format('M j, Y H:i') }} ({{ $timezone }})</div>
    </header>

    <h2>Tripmates</h2>
    <p>{{ $currentMembers->pluck('name')->implode(', ') }}</p>

    <h2>Total expenses</h2>
    <table>
        <tbody>
        @forelse($totals as $currency => $amount)
            <tr><th scope="row">{{ $currency }}</th><td class="num">{{ $money($amount, $currency) }}</td></tr>
        @empty
            <tr><td class="muted">No expenses recorded.</td></tr>
        @endforelse
        </tbody>
    </table>

    @if($records->isNotEmpty())
        <h2>Expense ledger</h2>
        <table class="wide">
            <thead><tr><th>Date</th><th>Title</th><th>Paid by</th><th>Shared by and split</th><th class="num">Amount</th></tr></thead>
            <tbody>
            @foreach($records->sortBy([['expense_date', 'asc'], ['id', 'asc']]) as $expense)
                @php
                    $payer = $expense->paid_by_member_id ?? $owner->id;
                    $amount = $minor($expense->amount, $expense->currency);
                @endphp
                <tr>
                    <td>{{ $date($expense->expense_date) }}</td>
                    <td>{{ $expense->description }}<div class="muted">{{ $categoriesConfig[$expense->category] ?? ucfirst($expense->category) }}</div></td>
                    <td>{{ $memberName($payer) }}</td>
                    <td class="split">@foreach($expense->split_details ?? [['member_id' => $payer, 'amount_minor' => $amount]] as $share)<div>{{ $memberName($share['member_id']) }}: {{ $money($share['amount_minor'], $expense->currency) }}</div>@endforeach</td>
                    <td class="num">{{ $money($amount, $expense->currency) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    <h2>Current balances</h2>
    @forelse($balances as $currency => $amounts)
        <table>
            <thead><tr><th>Tripmate ({{ $currency }})</th><th class="num">Net balance</th></tr></thead>
            <tbody>
            @foreach($currentMembers->keys()->merge(array_keys(array_filter($amounts)))->unique() as $id)
                @php($net = $amounts[$id] ?? 0)
                <tr><td>{{ $memberName($id) }}</td><td class="num">{{ $net > 0 ? 'Should receive '.$money($net, $currency) : ($net < 0 ? 'Owes '.$money(-$net, $currency) : 'Settled') }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @empty
        <p class="muted">Nothing to settle.</p>
    @endforelse

    <h2>Suggested settlements</h2>
    @forelse($suggestions as $suggestion)
        <p>{{ $memberName($suggestion['from']) }} owes {{ $memberName($suggestion['to']) }} {{ $money($suggestion['amount'], $suggestion['currency']) }}</p>
    @empty
        <p class="muted">No reimbursements outstanding.</p>
    @endforelse

    <h2>Recorded reimbursements</h2>
    @if($settlements->isEmpty())
        <p class="muted">None recorded.</p>
    @else
        <table>
            <thead><tr><th>Date</th><th>From</th><th>To</th><th class="num">Amount</th></tr></thead>
            <tbody>
            @foreach($settlements->sortBy('paid_on') as $payment)
                <tr><td>{{ $date($payment->paid_on) }}</td><td>{{ $memberName($payment->from_member_id) }}</td><td>{{ $memberName($payment->to_member_id) }}</td><td class="num">{{ $money($minor($payment->amount, $payment->currency), $payment->currency) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif
</main>
</body>
</html>
