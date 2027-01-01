<section class="dashboard-section mb-4" aria-labelledby="replan-comparison">
    <h2 id="replan-comparison">What changes</h2>
    @if($active)<p class="mt-2">Nothing has changed yet. Activate the revised plan above, or <a class="text-link" href="{{ route('traveler.itineraries.show', [$trip, $active]) }}">keep your current one</a>.</p>@endif
    <p class="mt-2">Estimated total {{ $version->currency }} {{ number_format($comparison['cost'][0], 2) }} → {{ $version->currency }} {{ number_format($comparison['cost'][1], 2) }}</p>
    @foreach($comparison['days'] as $date => $day)
        <h3 class="mt-4 font-semibold">{{ Carbon\CarbonImmutable::parse($date)->format('l, F j') }}@if($day['before'] === $day['after']) <span class="field-hint">· unchanged</span>@endif</h3>
        @if($day['before'] !== $day['after'])
            <div class="mt-2 grid gap-3 sm:grid-cols-2">
                @foreach(['before' => 'Before', 'after' => 'Revised'] as $side => $heading)
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="font-semibold">{{ $heading }}</p>
                        <ul class="mt-1">
                            @forelse($day[$side] as $visit)<li>{{ $visit['from'] }}–{{ $visit['to'] }} · {{ $visit['name'] }}</li>@empty<li class="field-hint">No visits</li>@endforelse
                        </ul>
                    </div>
                @endforeach
            </div>
        @endif
    @endforeach
    @if($comparison['dropped'])
        <h3 class="mt-4 font-semibold">Not in the revised plan</h3>
        <ul class="mt-2 list-disc pl-5">@foreach($comparison['dropped'] as $name => $reason)<li><strong>{{ $name }}</strong> — {{ $reason }}</li>@endforeach</ul>
    @endif
</section>
