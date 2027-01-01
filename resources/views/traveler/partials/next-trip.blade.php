{{-- The trip under way or the next one, with that day's plan. $next comes from TravelerDashboard::day(). --}}
@php
    $trip = $next['trip'];
    $planUrl = $next['version'] ? route('traveler.itineraries.show', [$trip, $next['version']->id]) : route('traveler.trips.show', $trip).'#trip-itinerary';
@endphp
<section class="ui-card next-trip" aria-labelledby="next-trip-heading">
    <div class="next-trip__photo">
        @if(isset($covers[$trip->id]))<img src="{{ $covers[$trip->id] }}" alt="">@endif
        <span class="status-tag is-on">{{ $next['tag'] }}</span>
        <div>
            <h2 id="next-trip-heading"><a href="{{ route('traveler.trips.show', $trip) }}">{{ $trip->title }}</a></h2>
            <p>{{ $route($trip) ?: 'No destination yet' }}</p>
        </div>
    </div>
    <div class="next-trip__plan">
        <h3>{{ $next['current'] ? 'Today’s plan' : 'First day, '.$trip->start_date->format('l, M j') }}</h3>
        @if($next['lines'])
            <ol class="day-line-list">
                @foreach($next['lines'] as $line)
                    <li @class(['is-leg' => $line['leg'], 'is-more' => ! $line['leg'] && ! $line['time']])><time>{{ $line['time'] }}</time>@if($line['leg'])<span>{{ $line['text'] }}</span>@else<strong class="font-semibold">{{ $line['text'] }}</strong>@endif</li>
                @endforeach
            </ol>
        @elseif($next['day'])
            <p>{{ $next['day']->title }}. Nothing is scheduled for this day.</p>
        @else
            <p>There is no day-by-day plan yet. Create the itinerary to see times, routes and costs here.</p>
        @endif
        @if($next['weather'] || $next['altitude'] || $next['permits'])
            <dl class="next-trip__facts">
                @if($next['weather'])
                    <div><x-planner-icon name="sun" /><div><dd>{{ round($next['weather']['max']) }}° / {{ round($next['weather']['min']) }}°C</dd><dt>{{ $next['weather']['rain'] }}% rain, {{ lcfirst($next['weather']['rating']['reason']) }}</dt></div></div>
                @endif
                @if($next['altitude'])
                    <div><x-planner-icon name="altitude" /><div><dd>About {{ number_format($next['altitude']) }} m</dd><dt>Highest point</dt></div></div>
                @endif
                @if($next['permits'])
                    <div class="is-wide"><x-planner-icon name="shield" /><div><dd>Tickets and permits</dd><dt>{{ $next['permits'] }}</dt></div></div>
                @endif
            </dl>
        @endif
        <div class="next-trip__actions">
            @if($next['proposed'])<p>This plan is still a proposal. Activate it to make it your itinerary.</p>@endif
            <div>
                <a class="button button-primary" href="{{ $planUrl }}">{{ ! $next['version'] ? 'Create the itinerary' : ($next['proposed'] ? 'Review ' : 'Open ').($next['current'] ? 'today’s plan' : 'the plan') }}</a>
                <a class="button button-outline" href="{{ route('traveler.trips.show', $trip) }}">Trip details</a>
            </div>
        </div>
    </div>
</section>
