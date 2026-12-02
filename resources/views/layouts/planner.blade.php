<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="Find places, arrange your stops and explore Nepal on the map.">
    <title>@yield('title', 'Explore Nepal | Smart Itinerary Planner')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="planner-body">
    <a href="#main-content" class="skip-link">Skip to place search</a>
    @yield('content')
</body>
</html>
