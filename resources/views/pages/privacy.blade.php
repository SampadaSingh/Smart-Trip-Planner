@extends('layouts.marketing')

@section('title', 'Privacy & terms | Smart Trip Planner')

@section('content')
    <section class="content-page section-space">
        <div class="site-container content-narrow">
            <p class="eyebrow">Privacy &amp; terms</p>
            <h1 class="display-heading">Clear expectations for your trip plan.</h1>
            <h2>Account and trip information</h2>
            <p>Your account details and any trip information you choose to save are used to provide itinerary-planning features. When you are signed in, the travel packages you open or save are remembered to suggest similar ones. Keep your login credentials private and sign out when using a shared device.</p>
            <h2>Estimates and travel arrangements</h2>
            <p>Travel time, route, and expense information is planning guidance based on available data and assumptions. It is not a quote, availability check, reservation, or safety assessment. You are responsible for independently verifying current local conditions and arranging travel services.</p>
            <h2>Location and maps</h2>
            <p>The application does not require continuous GPS tracking. Any progress or location information is manually reported by the traveler. Map and routing information may be incomplete or unavailable for unsupported segments.</p>
            <p><a class="text-link" href="{{ route('landing') }}">Return to the home page <span aria-hidden="true">&rarr;</span></a></p>
        </div>
    </section>
@endsection
