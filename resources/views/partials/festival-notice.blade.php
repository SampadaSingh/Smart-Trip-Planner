@php($festivals = \App\Support\FestivalCalendar::forTrip($trip))
@if($festivals->isNotEmpty())
    <section class="festival-notice" aria-labelledby="festival-notice-title">
        <h2 id="festival-notice-title">Festivals and holidays during your trip</h2>
        <ul>
            @foreach($festivals as $festival)
                <li>
                    <strong>{{ $festival['name'] }}</strong> · {{ \App\Support\FestivalCalendar::dates($festival) }}
                    <span class="festival-tag festival-tag-{{ $festival['level'] }}">{{ $festival['level'] === 'closures' ? 'Closures likely' : 'Crowds likely' }}</span>
                    <p>{{ $festival['advice'] }}</p>
                </li>
            @endforeach
        </ul>
        <p class="festival-small">Expected dates; lunar festivals can shift. <a class="text-link" href="{{ route('festivals') }}">Full calendar</a></p>
    </section>
@endif
@if($trip->end_date->gt(\App\Support\FestivalCalendar::coveredUntil()))
    <p class="field-hint">Festival dates are listed up to {{ \App\Support\FestivalCalendar::coveredUntil()->format('M j, Y') }}; check later dates yourself.</p>
@endif
