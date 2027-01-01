{{-- Recommended trip ideas from TripRecommendationService: sightseeing destinations and treks. --}}
<section class="dashboard-section" id="recommendations" aria-labelledby="recommendations-heading">
    <div class="dashboard-section-heading">
        <h2 id="recommendations-heading">Recommended for you</h2>
        <a class="text-link" href="{{ route('traveler.profile') }}">Tune preferences</a>
    </div>
    @if($recommendations === [])
        <p class="quiet-empty">No recommendations yet. Add interests in your profile or save a few places to get suggestions.</p>
    @else
        <ul class="ideas">@foreach(array_slice($recommendations, 0, 4) as $idea)@include('traveler.partials.idea', ['top' => $loop->first])@endforeach</ul>
        @if(count($recommendations) > 4)
            <details class="ideas-more">
                <summary class="text-link">See all {{ count($recommendations) }}</summary>
                <ul class="ideas">@foreach(array_slice($recommendations, 4) as $idea)@include('traveler.partials.idea', ['top' => false])@endforeach</ul>
            </details>
        @endif
    @endif
</section>
