{{-- Recommended trip ideas from TripRecommendationService: sightseeing destinations and treks. --}}
<section class="dashboard-section" id="recommendations" aria-labelledby="recommendations-heading">
    <div class="dashboard-section-heading">
        <div>
            <p class="eyebrow">Based on your preferences and trips</p>
            <h2 id="recommendations-heading">Recommended for you</h2>
        </div>
        <a class="text-link" href="{{ route('traveler.profile') }}">Tune preferences</a>
    </div>
    @if($recommendations === [])
        <p class="quiet-empty">No recommendations yet. Add interests in your profile or save a few places to get suggestions.</p>
    @else
        <div class="recommendation-grid">
            @foreach($recommendations as $idea)
                <article class="recommendation-card" data-recommendation="{{ $idea['key'] }}">
                    <p class="recommendation-kind">{{ $idea['kind'] === 'trek' ? 'Trekking' : 'Sightseeing' }}@if($idea['subtitle']) · {{ $idea['subtitle'] }}@endif</p>
                    <h3>{{ $idea['title'] }}</h3>
                    <ul class="recommendation-facts">
                        <li>{{ $idea['duration_days'] }} {{ $idea['duration_days'] === 1 ? 'day' : 'days' }}</li>
                        @if($idea['difficulty'])<li>{{ ucfirst($idea['difficulty']) }}</li>@endif
                        @if(!empty($idea['max_altitude_m']))<li>Up to {{ number_format($idea['max_altitude_m']) }} m</li>@endif
                    </ul>
                    @if($idea['description'])<p>{{ $idea['description'] }}</p>@endif
                    <p class="recommendation-budget"><strong>Budget:</strong> {{ $idea['budget'] }}</p>
                    @if($idea['accommodation'])<p class="recommendation-budget"><strong>Accommodation:</strong> {{ $idea['accommodation'] }}</p>@endif
                    <div class="recommendation-why">
                        <strong>Why this</strong>
                        <ul>@foreach($idea['reasons'] as $reason)<li>{{ $reason }}</li>@endforeach</ul>
                    </div>
                    @if($idea['action']['method'] === 'post')
                        <form method="POST" action="{{ $idea['action']['url'] }}">
                            @csrf
                            @foreach($idea['action']['fields'] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                            <button class="button button-outline button-small" type="submit">{{ $idea['action']['label'] }}</button>
                        </form>
                    @else
                        <a class="button button-outline button-small" href="{{ $idea['action']['url'] }}">{{ $idea['action']['label'] }}</a>
                    @endif
                    @if(!empty($idea['action']['note']))<p class="field-hint">{{ $idea['action']['note'] }}</p>@endif
                </article>
            @endforeach
        </div>
    @endif
</section>
