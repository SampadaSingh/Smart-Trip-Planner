<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="Find places, arrange your stops and explore Nepal on the map.">
    <title>@yield('title', 'Explore Nepal | Smart Trip Planner')</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php($traveler = auth()->user()?->is_active && auth()->user()->hasRole('traveler'))
<body @class(['ui planner-body', 'workspace-page' => $traveler])>
    <a href="#main-content" class="skip-link">Skip to place search</a>
    @if($traveler)
        <x-workspace-header />
    @else
        <x-navbar />
    @endif
    @yield('content')
    <x-footer />
</body>
</html>
