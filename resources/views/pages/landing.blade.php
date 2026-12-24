@extends('layouts.marketing')

@section('title', 'Smart Trip Planner | Plan your Nepal trip day by day')
@section('meta_description', 'Plan a Nepal trip around your dates, interests and budget. Get a route, a daily schedule and a cost estimate you can edit.')
@section('body_class', 'landing-page')

@php
    $isAdmin = (bool) auth()->user()?->hasRole('admin');
    $planUrl = auth()->check() ? ($isAdmin ? route('admin.dashboard') : route('traveler.trips.create')) : route('register');
    $today = today('Asia/Kathmandu')->toDateString();
@endphp

@section('content')
    <section class="lp-hero" aria-labelledby="hero-title">
        <img class="lp-hero__photo" src="{{ $heroImage }}" alt="Phewa Lake with the snow-covered Annapurna range behind it" fetchpriority="high">
        <div class="lp-hero__content">
            <h1 id="hero-title">Plan your Nepal trip, <em>day by day</em></h1>
            <p>Choose a place and your dates. You get a route, a daily schedule and a cost estimate, and you can change any of it.</p>

            @if($isAdmin)
                <a class="button button-primary lp-pill" href="{{ $planUrl }}">Open admin dashboard</a>
            @else
                {{-- Guests log in first and then return to the trip form with these choices filled in. --}}
                <form class="lp-search" method="GET" action="{{ route('traveler.trips.create') }}" aria-label="Start a trip">
                    <div class="lp-search__field lp-search__field--wide">
                        <x-planner-icon name="pin" />
                        <div>
                            <label for="hero_destination">Where to?</label>
                            <x-destination-picker id="hero_destination" name="destination_id" placeholder="Pokhara, Bhaktapur…" />
                        </div>
                    </div>
                    <div class="lp-search__field">
                        <x-planner-icon name="calendar" />
                        <div>
                            <label for="hero_start">From</label>
                            <input id="hero_start" name="start_date" type="date" min="{{ $today }}" data-trip-start>
                        </div>
                    </div>
                    <div class="lp-search__field">
                        <x-planner-icon name="calendar" />
                        <div>
                            <label for="hero_end">To</label>
                            <input id="hero_end" name="end_date" type="date" min="{{ $today }}" data-trip-end>
                        </div>
                    </div>
                    <div class="lp-search__field lp-search__field--narrow">
                        <div>
                            <label for="hero_travelers">Travellers</label>
                            <input id="hero_travelers" name="traveler_count" type="number" min="1" max="100" value="2" inputmode="numeric">
                        </div>
                    </div>
                    <button class="button button-primary lp-search__submit" type="submit">Start planning</button>
                </form>
            @endif
        </div>
    </section>

    <section class="lp-benefits site-container" id="about" aria-label="What the planner does">
        <div>
            <x-planner-icon name="bookmark" />
            <h2>Places that suit you</h2>
            <p>Ranked by your interests, pace and budget.</p>
        </div>
        <div>
            <x-planner-icon name="route" />
            <h2>A sensible route</h2>
            <p>Stops ordered to cut back-and-forth travel.</p>
        </div>
        <div>
            <x-planner-icon name="calendar" />
            <h2>A schedule per day</h2>
            <p>Visits fitted into the hours you have.</p>
        </div>
        <div>
            <x-planner-icon name="mountain" />
            <h2>Treks by stage</h2>
            <p>Overnight stops and altitude for each day.</p>
        </div>
    </section>

    <section class="lp-section site-container" id="destinations" aria-labelledby="destinations-title">
        <div class="lp-heading">
            <h2 id="destinations-title">Where to <em>begin</em></h2>
            <a class="lp-more" href="{{ route('geographic.explore') }}">See all destinations <x-planner-icon name="arrow" /></a>
        </div>
        <div class="lp-regions">
            @foreach($regions as $region)
                <a class="lp-photo-card" href="{{ $region['url'] }}">
                    <img src="{{ $region['image'] }}" alt="" loading="lazy" decoding="async">
                    <span class="lp-photo-card__text">
                        <strong>{{ $region['name'] }}</strong>
                        <span>{{ $region['text'] }}</span>
                    </span>
                    <span class="lp-photo-card__go"><x-planner-icon name="chevron" /></span>
                </a>
            @endforeach
        </div>
    </section>

    @if($places->isNotEmpty())
        <section class="lp-section site-container" aria-labelledby="places-title">
            <div class="lp-heading">
                <h2 id="places-title">Temples and stupas <em>worth the stop</em></h2>
            </div>
            <ul class="lp-places">
                @foreach($places as $place)
                    <li>
                        <a href="{{ $place['url'] }}">
                            <img src="{{ $place['image'] }}" alt="" loading="lazy" decoding="async">
                            <strong>{{ $place['name'] }}</strong>
                            @if($place['city'])<span>{{ $place['city'] }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if($treks->isNotEmpty())
        <section class="lp-section lp-treks-band" aria-labelledby="treks-title">
            <div class="site-container lp-treks">
                @if($trekImage)<img class="lp-treks__photo" src="{{ $trekImage }}" alt="The Ganesh Himal range seen from Suryachaur" loading="lazy" decoding="async">@endif
                <div class="lp-treks__list">
                    <div class="lp-heading">
                        <h2 id="treks-title">Walk into the <em>Himalaya</em></h2>
                        <a class="lp-more" href="{{ route('treks.index') }}">See all treks <x-planner-icon name="arrow" /></a>
                    </div>
                    <ul>
                        @foreach($treks as $trek)
                            <li>
                                <a href="{{ route('treks.show', $trek) }}">
                                    <span>
                                        <strong>{{ $trek->name }}</strong>
                                        <small>{{ implode(' · ', array_filter([
                                            $trek->region,
                                            $trek->typical_days ? $trek->typical_days.' days' : null,
                                            $trek->max_altitude_m ? 'up to '.number_format($trek->max_altitude_m).' m' : null,
                                        ])) }}</small>
                                    </span>
                                    @if(in_array($trek->difficulty, ['easy', 'moderate', 'hard'], true))<span class="lp-grade lp-grade--{{ $trek->difficulty }}">{{ ucfirst($trek->difficulty) }}</span>@endif
                                    <x-planner-icon name="chevron" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </section>
    @endif

    <section class="lp-section site-container lp-how" id="how-it-works" aria-labelledby="how-title">
        <div>
            <h2 id="how-title">How it <em>works</em></h2>
            <ol class="lp-steps">
                <li><h3>Tell us about the trip</h3><p>Destination, dates, interests, budget and the hours you want to be out each day.</p></li>
                <li><h3>Review the plan</h3><p>See the suggested places, their order and the estimated cost, with a note wherever information is missing.</p></li>
                <li><h3>Make it yours</h3><p>Add, remove or reorder stops, then print the plan or share expenses with your group.</p></li>
            </ol>
        </div>
        <div class="lp-preview">
            <div class="lp-preview__top">
                <div><small>Illustrative example</small><h3>Kathmandu Valley</h3></div>
                <span>Route planning preview</span>
            </div>
            <ol>
                <li><strong>Kathmandu</strong><span>Swayambhunath, then the old bazaars</span></li>
                <li><strong>Patan</strong><span>Durbar Square and Patan Museum</span></li>
                <li><strong>Bhaktapur</strong><span>Nyatapola Temple before sunset</span></li>
            </ol>
            <p>A sample order of stops, not a generated itinerary.</p>
        </div>
    </section>

    <section class="lp-section site-container lp-faq" id="faq" aria-labelledby="faq-title">
        <h2 id="faq-title">Good to know <em>before you go</em></h2>
        <div>
            <details open>
                <summary>Does Smart Trip Planner book travel or accommodation?</summary>
                <p>No. It helps organize a trip and estimate costs. You arrange and pay for transport, accommodation, tickets, permits, and other services independently.</p>
            </details>
            <details>
                <summary>Are travel times, routes, and costs guaranteed?</summary>
                <p>No. They are planning estimates based on available data. Check current prices, opening hours, routes and local conditions before you travel.</p>
            </details>
            <details>
                <summary>Does the application track my location?</summary>
                <p>No. There is no continuous GPS tracking. You enter trip progress and location updates yourself.</p>
            </details>
            <details>
                <summary>Does every route include trail directions?</summary>
                <p>No. Road routing covers supported road segments only. Treks are shown as day-by-day stages, not turn-by-turn trail navigation.</p>
            </details>
        </div>
    </section>

    <section class="site-container lp-cta" aria-labelledby="cta-title">
        <div class="lp-cta__box">
            <svg class="lp-flags" viewBox="0 0 1200 90" preserveAspectRatio="xMidYMin slice" aria-hidden="true" focusable="false">
                <path d="M0 6Q300 86 600 6Q900 86 1200 6" fill="none" stroke="#fff" stroke-opacity=".5" stroke-width="1.5" />
                @php
                    // Prayer flags repeat in their traditional order: blue, white, red, green, yellow.
                    $colours = ['#3f7fc1', '#f7f5ee', '#cf4a3c', '#4fa36f', '#f0c04a'];
                    // The same two curves as the string above, sampled at even steps.
                    $string = function (float $t): array {
                        [$a, $b, $c] = $t < 1 ? [[0, 6], [300, 86], [600, 6]] : [[600, 6], [900, 86], [1200, 6]];
                        $u = $t < 1 ? $t : $t - 1;

                        return array_map(fn ($i) => (1 - $u) ** 2 * $a[$i] + 2 * (1 - $u) * $u * $b[$i] + $u ** 2 * $c[$i], [0, 1]);
                    };
                @endphp
                @for($i = 0; $i < 30; $i++)
                    @php([$x, $y] = $string(($i + 0.5) / 15))
                    <rect x="{{ round($x - 13, 1) }}" y="{{ round($y, 1) }}" width="26" height="30" fill="{{ $colours[$i % 5] }}" />
                @endfor
            </svg>
            <h2 id="cta-title">Ready to see Nepal?</h2>
            <p>Planning is free, and your trip stays editable.</p>
            <a class="button lp-cta__button" href="{{ $planUrl }}">{{ $isAdmin ? 'Open admin dashboard' : 'Plan a trip' }}</a>
        </div>
    </section>
@endsection
