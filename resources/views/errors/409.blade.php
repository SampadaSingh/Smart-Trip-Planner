@extends('layouts.traveler')
@section('title','Trip changed')
@section('content')
<div class="dashboard-section"><h1>This trip changed in another tab</h1><p class="mt-3">Your changes were not saved. Open the current trip, review the latest settings and try again.</p><a class="button button-primary mt-4" href="{{ route('traveler.trips.index') }}">Open my trips</a></div>
@endsection
