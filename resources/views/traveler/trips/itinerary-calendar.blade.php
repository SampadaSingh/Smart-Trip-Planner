@extends('layouts.traveler')

@section('title', 'Calendar · '.$trip->title)

@section('content')
    @php
        $labels = ['completed' => ['Done', 'bg-emerald-50 text-emerald-800'], 'skipped' => ['Skipped', 'bg-amber-50 text-amber-800'],
            'in_progress' => ['In progress', 'bg-violet-50 text-violet-800'], 'unavailable' => ['Unavailable', 'bg-slate-100 text-slate-700'],
            'planned' => ['Planned', 'bg-sky-50 text-sky-800']];
        // Narrow screens show a solid bar per visit instead of its name.
        $bars = ['completed' => 'max-sm:bg-emerald-500', 'skipped' => 'max-sm:bg-amber-500', 'in_progress' => 'max-sm:bg-violet-500',
            'unavailable' => 'max-sm:bg-slate-400', 'planned' => 'max-sm:bg-sky-500'];
        $visitsOn = fn ($day) => collect($stops->get($day->id, []))->whereNotIn('stop_type', ['rest', 'meal', 'overnight'])->values();
        $name = fn ($stop) => $short($stop->title_override) ?? $attractions->get($stop->attraction_id)?->name ?? ucfirst(str_replace('_', ' ', $stop->stop_type));
        $chosen = $days[$selected];
    @endphp
    <section class="workspace-welcome">
        <div>
            <p class="eyebrow">{{ $trip->title }}</p>
            <h1>Trip calendar</h1>
            <p>{{ $trip->start_date->format('M j') }} – {{ $trip->end_date->format('M j, Y') }} · Version {{ $version->version_number }} · {{ $timezone }}</p>
        </div>
        <div class="trip-overview-actions">
            <a class="button button-outline button-small" href="{{ route('traveler.itineraries.show', [$trip, $version->id, 'day' => $chosen->id]) }}">List and map</a>
            <a class="text-link" href="{{ route('traveler.trips.show', $trip) }}">Back to trip</a>
        </div>
    </section>

    @if($unactivated)
        <p class="notice">Showing your latest changes, which are not activated yet. <a class="text-link" href="{{ route('traveler.itineraries.show', [$trip, $version->id]) }}">Review and activate</a></p>
    @endif

    <section class="dashboard-section" aria-label="Trip days">
        <div class="grid grid-cols-7 gap-1 text-center text-xs text-slate-600" aria-hidden="true">
            @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)<span>{{ $weekday }}</span>@endforeach
        </div>
        <div class="mt-1 grid grid-cols-7 gap-1">
            @foreach($dates as $date)
                @php($day = $days->get($date->toDateString()))
                @if($day)
                    <a href="{{ route('traveler.itineraries.calendar', [$trip, $version->id, 'date' => $date->toDateString()]) }}"
                        class="flex min-h-24 min-w-0 flex-col gap-1 rounded-lg border p-1.5 {{ $date->toDateString() === $selected ? 'border-brand-deep ring-2 ring-brand-deep' : 'border-slate-200' }}"
                        @if($date->toDateString() === $selected) aria-current="true" @endif
                        aria-label="{{ $date->format('l, F j') }}, {{ $visitsOn($day)->count() }} visits">
                        <span class="text-xs font-semibold">{{ $date->format($date->day === 1 || $loop->first ? 'M j' : 'j') }}@if($date->toDateString() === $today)<span class="hidden sm:inline"> · Today</span>@endif</span>
                        @foreach($visitsOn($day) as $stop)
                            <span class="block h-1.5 truncate rounded sm:h-auto sm:px-1 sm:py-0.5 sm:text-xs {{ $labels[$stop->status][1] }} {{ $bars[$stop->status] }}"><span class="hidden sm:inline">{{ $name($stop) }}</span></span>
                        @endforeach
                    </a>
                @else
                    <div class="min-h-24 min-w-0 rounded-lg border border-slate-100 p-1.5 text-xs text-slate-400">{{ $date->format($date->day === 1 || $loop->first ? 'M j' : 'j') }}</div>
                @endif
            @endforeach
        </div>
    </section>

    <section class="dashboard-section mt-6" id="calendar-day">
        <h2>{{ Carbon\CarbonImmutable::parse($selected)->format('l, F j') }}</h2>
        <ul class="mt-3 divide-y divide-slate-200">
            @forelse($visitsOn($chosen) as $stop)
                @php($visit = $visits->get($stop->id))
                <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                    <span class="w-28 text-slate-600">{{ $time($stop->planned_arrival, $selected) }} – {{ $time($stop->planned_departure, $selected) }}</span>
                    <span class="min-w-0 flex-1">{{ $name($stop) }}
                        @if($visit && ($visit->actual_start_at || $visit->actual_end_at))<span class="field-hint block">Actual {{ $time($visit->actual_start_at, $selected) }} – {{ $time($visit->actual_end_at, $selected) }}</span>@endif
                    </span>
                    <span class="rounded-lg px-2 py-0.5 text-sm font-semibold {{ $labels[$stop->status][1] }}">{{ $labels[$stop->status][0] }}</span>
                </li>
            @empty
                <li class="py-3">{{ $chosen->day_type === 'rest' ? 'Rest day.' : 'No visits on this day.' }}</li>
            @endforelse
        </ul>
    </section>
@endsection
