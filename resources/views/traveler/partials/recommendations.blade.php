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
        <ul class="trip-card-grid">
            @foreach($recommendations as $idea)
                @php
                    $isTrek = $idea['kind'] === 'trek';
                    $chips = [['label' => $isTrek ? (($idea['route_type'] ?? 'trek') === 'hike' ? 'Day hike' : 'Trek') : 'Sightseeing', 'tone' => 'kind']];
                    if ($idea['difficulty']) {
                        $chips[] = ['label' => ucfirst($idea['difficulty']), 'tone' => $idea['difficulty']];
                    }
                    if (!empty($idea['max_altitude_m'])) {
                        $chips[] = ['label' => number_format($idea['max_altitude_m']).' m', 'tone' => 'alt'];
                    }
                    $badges = $idea['existing'] ? [['label' => 'In your trips', 'tone' => 'success']] : ($loop->first ? [['label' => 'Top match', 'tone' => 'accent']] : []);
                    $href = $idea['action']['method'] === 'get' ? $idea['action']['url'] : null;
                @endphp
                <li>
                    <x-trip-card data-recommendation="{{ $idea['key'] }}"
                        :kind="$isTrek ? ($idea['route_type'] ?? 'trek') : 'sightseeing'" :title="$idea['title']" :href="$href"
                        :place="$idea['place'] ?? $idea['subtitle']" :days="$idea['duration_days']" :chips="$chips" :badges="$badges"
                        :excerpt="$idea['description']" :image="$idea['image']['url'] ?? null" :image-credit="$idea['image']['credit'] ?? null"
                        :price-lead="$idea['price']['lead'] ?? 'Budget'" :price="$idea['price']['amount'] ?? null" :price-note="$idea['price']['note'] ?? $idea['budget']"
                        :action="$idea['action']">
                        @if($idea['accommodation'])<p class="trip-card__note">Lodging: {{ $idea['accommodation'] }}</p>@endif
                        <details class="trip-card__why">
                            <summary>Why this</summary>
                            <ul>@foreach($idea['reasons'] as $reason)<li>{{ $reason }}</li>@endforeach</ul>
                        </details>
                        @if(!empty($idea['action']['note']))<p class="trip-card__note">{{ $idea['action']['note'] }}</p>@endif
                    </x-trip-card>
                </li>
            @endforeach
        </ul>
    @endif
</section>
