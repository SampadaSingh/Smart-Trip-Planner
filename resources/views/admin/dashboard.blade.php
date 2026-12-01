@extends('layouts.admin')

@section('title', 'Administration dashboard')

@section('content')
    <section class="workspace-welcome">
        <div>
            <p class="eyebrow">Protected administrator workspace</p>
            <h1>Application overview</h1>
            <p>Review current accounts and saved trips. Travel data management is coming soon.</p>
        </div>
    </section>

    <section class="admin-metrics" aria-label="Current database totals">
        <article class="admin-metric">
            <span class="metric-label">Registered accounts</span>
            <strong>{{ number_format($userCount) }}</strong>
            <span class="metric-note">All account roles</span>
        </article>
        <article class="admin-metric">
            <span class="metric-label">Travelers</span>
            <strong>{{ number_format($travelerCount) }}</strong>
            <span class="metric-note">Active traveler role records</span>
        </article>
        <article class="admin-metric">
            <span class="metric-label">Saved trip records</span>
            <strong>{{ number_format($tripCount) }}</strong>
            <span class="metric-note">All non-deleted trip records</span>
        </article>
    </section>

    <section class="admin-foundation-note">
        <p class="eyebrow">Next administration modules</p>
        <h2>Curated travel data comes first.</h2>
        <p>Destination and attraction tools are coming soon, followed by transport, trekking, and data-quality reports.</p>
    </section>
@endsection
