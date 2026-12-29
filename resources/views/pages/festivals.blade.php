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
        @forelse($months as $month => $festivals)
            <section class="festival-month">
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
    </article>
@endsection
