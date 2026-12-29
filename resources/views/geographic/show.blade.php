@extends('layouts.marketing')
@section('title', $place->name.' | Smart Trip Planner')
@section('content')
<article class="site-container geographic-page">
    <a class="text-link" href="{{ route('geographic.explore', ['catalog' => 'attractions', 'destination_id' => $place->destination_id]) }}">← Explore {{ $place->destination?->name }}</a>
    <header class="workspace-welcome mt-6">
        <div>
            <p class="eyebrow">{{ $place->category?->name ?? 'Place' }} · {{ $place->destination?->name }}</p>
            <h1>{{ $place->name }}@if($place->local_name) <span class="text-base font-normal text-slate-500">({{ $place->local_name }})</span>@endif</h1>
            @if($summary = $place->description ?: $factSummary)<p>{{ $summary }}</p>@endif
        </div>
    </header>
    @if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
    <div class="discovery-layout">
        <div>
            @if($place->media->isNotEmpty())
                <div class="mb-5 grid gap-3 sm:grid-cols-2">
                    @foreach($place->media as $photo)
                        @php
                            $photoUrl = $photo->displayUrl();
                        @endphp
                        @if($photoUrl)
                            <figure class="rounded border border-slate-200 p-2">
                                <img class="itinerary-photo w-full" src="{{ $photoUrl }}" alt="{{ $photo->caption ?? $place->name }}" loading="lazy">
                                <figcaption class="field-hint mt-2 text-xs">
                                    {{ $photo->formattedAttribution() }}
                                </figcaption>
                            </figure>
                        @endif
                    @endforeach
                </div>
            @elseif($place->image_path)
                <figure class="mb-5"><img class="itinerary-photo" src="{{ asset($place->image_path) }}" alt="{{ $place->name }}" loading="lazy"></figure>
            @endif

            <dl class="place-facts">
                @foreach(['address' => 'Address', 'opening_hours' => 'Opening hours', 'phone' => 'Contact phone', 'email' => 'Contact email'] as $field => $label)
                    @if(filled($place->$field))<div><dt>{{ $label }}</dt><dd>{{ $place->$field }}</dd></div>@endif
                @endforeach
                @if($accessibility = $place->visitorAccessibility())<div><dt>Accessibility</dt><dd>{{ $accessibility }}</dd></div>@endif
                @if($place->estimated_visit_minutes)<div><dt>Suggested visit</dt><dd>About {{ $place->estimated_visit_minutes }} minutes</dd></div>@endif
                @if(filled($place->indoor_outdoor) && $place->indoor_outdoor !== 'unknown')<div><dt>Indoor / outdoor</dt><dd>{{ ucfirst(str_replace('_', ' ', $place->indoor_outdoor)) }}</dd></div>@endif
                @php
                    $suitability = collect(['Children' => $place->child_suitability, 'Elderly' => $place->elderly_suitability, 'Mobility' => $place->mobility_suitability])
                        ->reject(fn ($value) => blank($value) || $value === 'unknown')->map(fn ($value, $label) => $label.': '.str_replace('_', ' ', $value));
                @endphp
                @if($suitability->isNotEmpty())<div><dt>Suitability</dt><dd>{{ $suitability->implode(' · ') }}</dd></div>@endif
                @if($place->aliases->isNotEmpty())
                    <div><dt>Alternate names & transliterations</dt><dd>{{ $place->aliases->pluck('alias')->unique()->implode(', ') }}</dd></div>
                @endif
                @php $visitor = \App\Services\TravelPackages\VisitorType::current(); @endphp
                @php $fee = $place->displayFee($visitor); @endphp
                <div><dt>Entry fee{{ $visitor === 'nepali' && $place->nepali_entrance_fee !== null ? ' (Nepali)' : '' }}{{ $visitor === 'nepali' && $place->nepali_entrance_fee === null && (float) $place->entrance_fee > 0 ? ' (standard; Nepali price not recorded)' : '' }}</dt><dd>@if($fee === null && $place->entrance_fee !== null)Depends on your nationality. <a class="text-link" href="{{ auth()->check() ? route('dashboard') : route('login') }}">{{ auth()->check() ? 'Set it in your profile' : 'Log in to see it' }}</a> @elseif($fee === null)Not listed; check before you go @elseif((float) $fee === 0.0)Free @else{{ $fee }} {{ $place->fee_currency }}{{ $place->fee_basis ? ' '.str_replace('_', ' ', $place->fee_basis) : '' }}@endif</dd></div>
                @if($place->visitor_notes)<div><dt>Visitor notes</dt><dd>{{ $place->visitor_notes }}</dd></div>@endif
            </dl>
            @php
                $weather = app(\App\Services\Weather\WeatherSuitability::class);
                $forecast = $place->latitude !== null ? array_slice($weather->forecast((float) $place->latitude, (float) $place->longitude), 0, 7, true) : [];
                $indoor = $place->indoor_outdoor === 'indoor' || (in_array($place->indoor_outdoor, [null, '', 'unknown'], true) && $place->category?->name === 'Museum');
            @endphp
            @php
                $season = $place->latitude !== null ? app(\App\Services\Weather\SeasonGuide::class)->summary((float) $place->latitude, (float) $place->longitude,
                    $place->name, (string) $place->category?->name, $place->indoor_outdoor === 'indoor', (string) $place->destination?->name) : [];
                $visitMonth = (int) substr($availabilityDate, 5, 2);
                $monthName = \Carbon\CarbonImmutable::create(2000, $visitMonth, 1)->format('F');
            @endphp
            @if($season)
                @if(isset($season['poor'][$visitMonth]))
                    <p class="season-warning" role="note">Not suitable in {{ $monthName }}: {{ lcfirst($season['poor'][$visitMonth]) }}.</p>
                @endif
                @if($season['best'] === 'All year')<p class="season-best"><strong>Good to visit any time of year</strong></p>
                @elseif($season['best'])<p class="season-best"><strong>Best months to visit:</strong> {{ $season['best'] }}, {{ $season['note'] }}</p>@endif
            @endif
            @if($forecast)
                <section class="weather-panel" aria-labelledby="weather-heading">
                    <h2 id="weather-heading">Weather for a visit</h2>
                    <ul>
                        @foreach($forecast as $date => $day)
                            @php $rating = $weather->rate($day, $indoor, $place->category?->name === 'Viewpoint'); @endphp
                            <li>
                                <strong>{{ \Carbon\CarbonImmutable::parse($date)->format('D, M j') }}</strong>
                                <x-weather-badge :rating="$rating" />
                                <span>{{ $rating['reason'] }} · {{ $rating['summary'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="field-hint">Forecast by <a class="text-link" href="https://open-meteo.com/" target="_blank" rel="noopener noreferrer">Open-Meteo</a>. It can change, so check again before you go.</p>
                </section>
            @endif
            @if($availability['status'] !== 'unknown')@include('geographic.schedule-preview')@endif
            @foreach(['website' => 'Visit website'] as $field => $label)
                @if($place->$field && in_array(strtolower(parse_url($place->$field, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true))
                    <a class="text-link mr-5" href="{{ $place->$field }}" target="_blank" rel="noopener noreferrer">{{ $label }} ↗</a>
                @endif
            @endforeach
            <p class="field-hint mt-4">The map pin may not mark the exact entrance. Check opening hours and access before you go.</p>
            @auth
                @if(auth()->user()->is_active && auth()->user()->hasRole('traveler'))
                    <form method="POST" action="{{ route($saved ? 'traveler.saved-places.destroy' : 'traveler.saved-places.store', $place) }}" class="mt-5">
                        @csrf
                        @if($saved)@method('DELETE')@endif
                        <button class="button button-primary" type="submit">{{ $saved ? 'Remove from saved places' : 'Save place' }}</button>
                    </form>
                @endif
            @endauth
        </div>
        <x-maps.interactive-map :config="['tiles' => config('geographic.tiles'), 'places' => [app(\App\Services\Geographic\GeographicCatalogService::class)->serialize($place)]]" />
    </div>
    <p class="source-note">Place information © OpenStreetMap contributors (ODbL).</p>
</article>
@endsection
