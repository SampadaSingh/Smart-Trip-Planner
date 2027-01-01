@extends(auth()->check() ? (auth()->user()->hasRole('admin') ? 'layouts.admin' : 'layouts.traveler') : 'layouts.marketing')

@section('title', 'Festivals and holidays in Nepal | Smart Trip Planner')

@section('content')
    <article @class(['festival-page', 'site-container geographic-page' => ! auth()->check()])>
        <header class="workspace-welcome">
            <div>
                <p class="eyebrow">Plan around them</p>
                <h1>Festival and holiday calendar</h1>
                <p>Expected dates. Festivals follow the lunar calendar and can shift, so confirm before booking.</p>
            </div>
        </header>
        @if(count($months) > 1 && ! auth()->user()?->hasRole('admin'))
            <div class="month-filter" role="group" aria-label="Show one month" data-month-filter hidden>
                <button type="button" value="" aria-pressed="true">All months</button>
                @foreach($months as $month => $festivals)<button type="button" value="{{ $month }}" aria-pressed="false">{{ $month }}</button>@endforeach
            </div>
        @endif
        <div class="festival-months">
        @forelse($months as $month => $festivals)
            <section class="festival-month" data-month="{{ $month }}">
                <h2>{{ $month }}</h2>
                <ul>
                    @foreach($festivals as $festival)
                        <li>
                            <strong>{{ $festival['name'] }}</strong> · {{ \App\Support\FestivalCalendar::dates($festival) }}
                            <span class="festival-tag festival-tag-{{ $festival['level'] }}">{{ $festival['level'] === 'closures' ? 'Closures likely' : 'Crowds likely' }}</span>
                            <p>{{ $festival['towns'] ? implode(', ', $festival['towns']) : 'Nationwide' }}. {{ $festival['advice'] }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <p>No upcoming festival dates are listed yet.</p>
        @endforelse
        </div>
    </article>
@endsection
