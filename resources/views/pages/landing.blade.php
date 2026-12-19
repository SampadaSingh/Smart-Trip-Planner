@extends('layouts.marketing')

@section('title', 'Smart Trip Planner | Plan a better trip')
@section('meta_description', 'Create thoughtful Nepal itineraries with personalized place suggestions, practical scheduling, supported routes, and clear budget estimates.')

@section('content')
    <section class="landing-hero">
        <div class="site-container">
            <div class="grid items-center gap-8 lg:grid-cols-12 lg:gap-12">
                <div class="min-w-0 lg:col-span-5">
                    <p class="eyebrow"><span class="eyebrow-dot"></span> Made for exploring Nepal</p>
                    <h1>Plan a trip that feels <span>like yours.</span></h1>
                    <p class="landing-hero-copy">Bring the places you care about into one practical itinerary—with a considered route, time for each day, and budget estimates you can understand.</p>
                    <div class="landing-hero-actions">
                        @auth
                            <a class="button button-primary" href="{{ auth()->user()->hasRole('admin') ? route('admin.dashboard') : route('traveler.dashboard') }}">Open your workspace <span aria-hidden="true">&rarr;</span></a>
                            <a class="button button-outline" href="{{ route('landing') }}#destinations">Explore destinations</a>
                        @else
                            <a class="button button-primary" href="{{ route('register') }}">Plan a trip <span aria-hidden="true">&rarr;</span></a>
                            <a class="button button-outline" href="{{ route('landing') }}#destinations">Explore destinations</a>
                        @endauth
                    </div>
                    <p class="hero-note">Planning estimates only. You make your own travel arrangements.</p>
                </div>
                <div class="min-w-0 lg:col-span-7">
                    <figure class="hero-photo">
                        <img src="{{ asset('images/destinations/pokhara-phewa-lake.jpg') }}" alt="Phewa Lake and the surrounding landscape in Pokhara, Nepal" fetchpriority="high">
                        <figcaption>
                            <span>Pokhara, Nepal</span>
                            <a href="https://commons.wikimedia.org/wiki/File:Pokhara,_Phewa_Lake,_Nepal.jpg" target="_blank" rel="noopener noreferrer">Photo: Vyacheslav Argenberg, CC BY 4.0</a>
                        </figcaption>
                    </figure>
                </div>
            </div>
            <div class="trip-type-strip" aria-label="Supported trip types">
                <span>Plan for your kind of journey</span>
                <ul>
                    <li>City</li>
                    <li>Intercity</li>
                    <li>Hiking</li>
                    <li>Trekking</li>
                </ul>
            </div>
        </div>
    </section>

    <section class="planning-intro section-space" id="about">
        <div class="site-container">
            <div class="grid items-end gap-6 lg:grid-cols-12">
                <div class="min-w-0 lg:col-span-7">
                    <p class="eyebrow">A little more thought, built into your plan</p>
                    <h2 class="display-heading">Travel planning is more than choosing places.</h2>
                </div>
                <div class="min-w-0 lg:col-span-5">
                    <p class="section-lead">Smart Trip Planner helps connect what you want to see with the time you have, the way you like to travel, and what you expect to spend.</p>
                </div>
            </div>
            <div class="feature-row">
                <article class="feature-item">
                    <span class="feature-index">01</span>
                    <div>
                        <h3>Recommendations with a reason</h3>
                        <p>Places can be ranked around your interests, priorities, travel pace, and budget—not just listed together.</p>
                    </div>
                </article>
                <article class="feature-item">
                    <span class="feature-index">02</span>
                    <div>
                        <h3>A route that makes sense</h3>
                        <p>Selected stops are arranged using supported travel information, with limitations made clear.</p>
                    </div>
                </article>
                <article class="feature-item">
                    <span class="feature-index">03</span>
                    <div>
                        <h3>Days you can plan around</h3>
                        <p>See how visits can fit across your dates and available hours, with time and cost estimates kept visible.</p>
                    </div>
                </article>
            </div>
        </div>
    </section>

    <section class="destination-section section-space" id="destinations">
        <div class="site-container">
            <div class="section-heading-row">
                <div>
                    <p class="eyebrow">Start with a place</p>
                    <h2 class="display-heading">A few ways into Nepal</h2>
                </div>
                <p class="section-lead">Begin with a city, a valley, or a lakeside base. The initial curated focus is Kathmandu Valley and Pokhara.</p>
            </div>
            <div class="destination-grid grid gap-6 md:grid-cols-12">
                <div class="min-w-0 md:col-span-7">
                    <article class="destination-feature">
                        <img src="{{ asset('images/destinations/kathmandu-durbar-square.jpg') }}" alt="Traditional pagoda architecture at Kathmandu Durbar Square" loading="lazy">
                        <div class="destination-copy">
                            <p class="destination-kicker">Heritage &amp; culture</p>
                            <h3>Kathmandu Valley</h3>
                            <p>Explore a rich mix of historic places, neighborhoods, and cultural sites at a pace that suits your trip.</p>
                            @auth
                                <a href="{{ auth()->user()->hasRole('admin') ? route('admin.dashboard') : route('traveler.dashboard') }}">Open your workspace <span aria-hidden="true">&rarr;</span></a>
                            @else
                                <a href="{{ route('register') }}">Start with Kathmandu <span aria-hidden="true">&rarr;</span></a>
                            @endauth
                        </div>
                        <p class="image-credit"><a href="https://commons.wikimedia.org/wiki/File:Historic_Pagoda_Style_Architecture_in_Kathmandu_Durbar_Square-IMG_4069.jpg" target="_blank" rel="noopener noreferrer">Photo: Bijay Chaurasia, CC BY-SA 4.0</a></p>
                    </article>
                </div>
                <div class="min-w-0 md:col-span-5">
                    <article class="destination-side">
                        <img src="{{ asset('images/destinations/pokhara-phewa-lake.jpg') }}" alt="Phewa Lake in Pokhara" loading="lazy">
                        <p class="image-credit"><a href="https://commons.wikimedia.org/wiki/File:Pokhara,_Phewa_Lake,_Nepal.jpg" target="_blank" rel="noopener noreferrer">Photo: Vyacheslav Argenberg, CC BY 4.0</a></p>
                        <div class="destination-copy">
                            <p class="destination-kicker">Lakeside &amp; outdoors</p>
                            <h3>Pokhara</h3>
                            <p>Shape a city or outdoor itinerary around the places and activities that matter to you.</p>
                            @auth
                                <a href="{{ auth()->user()->hasRole('admin') ? route('admin.dashboard') : route('traveler.dashboard') }}">Open your workspace <span aria-hidden="true">&rarr;</span></a>
                            @else
                                <a href="{{ route('register') }}">Start with Pokhara <span aria-hidden="true">&rarr;</span></a>
                            @endauth
                        </div>
                    </article>
                </div>
            </div>
            <p class="source-note">Destination photography is credited to its creators above. The initial dataset is curated and does not represent complete coverage of Nepal.</p>
        </div>
    </section>

    <section class="how-section section-space" id="how-it-works">
        <div class="site-container">
            <div class="section-heading-row">
                <div>
                    <p class="eyebrow">A clear planning process</p>
                    <h2 class="display-heading">From your preferences to a day-by-day plan</h2>
                </div>
                <p class="section-lead">The itinerary is shaped by your choices and supported travel data—not by an AI chatbot.</p>
            </div>
            <div class="steps-row">
                <article class="step-item">
                    <span class="step-number">1</span>
                    <h3>Tell us what matters</h3>
                    <p>Set your destination, dates, interests, budget, travel pace, and daily availability.</p>
                </article>
                <article class="step-item">
                    <span class="step-number">2</span>
                    <h3>Review a thoughtful route</h3>
                    <p>Compare suitable places and a proposed visiting order, with feasibility notes where information is incomplete.</p>
                </article>
                <article class="step-item">
                    <span class="step-number">3</span>
                    <h3>Make each day your own</h3>
                    <p>Review the schedule and cost estimates, then adjust the stops before you travel.</p>
                </article>
            </div>
        </div>
    </section>

    <section class="preview-section section-space" aria-labelledby="itinerary-preview-heading">
        <div class="site-container">
            <div class="grid items-center gap-10 lg:grid-cols-12 lg:gap-12">
                <div class="min-w-0 lg:col-span-5">
                    <p class="eyebrow">A planning preview</p>
                    <h2 class="display-heading" id="itinerary-preview-heading">See how the pieces come together.</h2>
                    <p class="section-lead">A trip plan can bring selected places, a visit order, available time, and estimated costs into one view.</p>
                    <p class="source-note">The sequence shown here is illustrative only. It is not a generated itinerary or a verified travel schedule.</p>
                </div>
                <div class="min-w-0 lg:col-span-7">
                    <div class="itinerary-preview">
                        <div class="preview-topline">
                            <div>
                                <span class="preview-label">Illustrative example</span>
                                <h3>Kathmandu Valley</h3>
                            </div>
                            <span class="preview-days">Sample stop order</span>
                        </div>
                        <ol class="preview-stops">
                            <li><span class="stop-count">1</span><span><strong>Kathmandu</strong><small>Choose a place that fits your interests</small></span></li>
                            <li><span class="stop-count">2</span><span><strong>Patan</strong><small>Review the supported connection</small></span></li>
                            <li><span class="stop-count">3</span><span><strong>Bhaktapur</strong><small>Adjust your day before saving</small></span></li>
                        </ol>
                        <div class="preview-footnote">No times, distances, or prices are implied in this example.</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="route-preview-section section-space" id="route-preview">
        <div class="site-container">
            <div class="grid items-center gap-10 lg:grid-cols-12 lg:gap-12">
                <div class="min-w-0 lg:col-span-6">
                    <div class="route-preview-panel">
                        <div class="route-preview-header">
                            <span class="route-status-dot"></span>
                            <span>Route planning preview</span>
                            <span class="route-status">Schematic</span>
                        </div>
                        <div class="route-preview-body">
                            <div class="route-stop"><span>01</span><strong>Starting point</strong></div>
                            <div class="route-connector" aria-hidden="true"></div>
                            <div class="route-stop"><span>02</span><strong>Selected place</strong></div>
                            <div class="route-connector" aria-hidden="true"></div>
                            <div class="route-stop"><span>03</span><strong>Next planned stop</strong></div>
                        </div>
                        <p class="route-preview-note">Illustrative layout—not a real map or route. Supported route geometry is shown only when reliable data exists.</p>
                    </div>
                </div>
                <div class="min-w-0 lg:col-span-6">
                    <p class="eyebrow">Know what the route can tell you</p>
                    <h2 class="display-heading">Useful route context, without pretending every path is mapped.</h2>
                    <p class="section-lead">Supported road segments may use road-routing data. Curated trekking stages are shown in sequence; trail geometry is displayed only when reliable data is available.</p>
                    <a class="text-link" href="{{ route('landing') }}#faq">Read about route and cost estimates <span aria-hidden="true">&rarr;</span></a>
                </div>
            </div>
        </div>
    </section>

    <section class="faq-section section-space" id="faq">
        <div class="site-container">
            <div class="faq-heading">
                <p class="eyebrow">Before you set out</p>
                <h2 class="display-heading">A few useful things to know.</h2>
            </div>
            <div class="faq-list">
                <details>
                    <summary>Does Smart Trip Planner book travel or accommodation?</summary>
                    <p>No. It helps organize a trip and estimate costs. You arrange and pay for transport, accommodation, tickets, permits, and other services independently.</p>
                </details>
                <details>
                    <summary>Are travel times, routes, and costs guaranteed?</summary>
                    <p>No. They are planning estimates based on available data and configured assumptions. Verify current prices, opening hours, routes, and local conditions before travelling.</p>
                </details>
                <details>
                    <summary>Does the application track my location?</summary>
                    <p>No continuous GPS tracking is required. Trip progress and location updates are entered manually by the traveler.</p>
                </details>
                <details>
                    <summary>Does every route include trail directions?</summary>
                    <p>No. Road routing is limited to supported road segments. Trekking is represented with curated stage information, not turn-by-turn trail navigation.</p>
                </details>
            </div>
        </div>
    </section>
@endsection
