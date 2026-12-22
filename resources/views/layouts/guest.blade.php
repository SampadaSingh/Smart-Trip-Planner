{{-- Login, registration and password pages: a photo panel beside one short form. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} | Smart Trip Planner</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="auth-page">
    <div class="auth-photo">
        <img src="{{ asset('images/destinations/kathmandu-durbar-square.jpg') }}" alt="">
        <p>Your Nepal trip, <em>planned day by day.</em></p>
    </div>
    <div class="auth-side">
        <header><x-brand :href="route('landing')" /></header>
        <main class="auth-card">
            <h1>{{ $title }}</h1>
            @if($intro)<p class="auth-card__intro">{{ $intro }}</p>@endif
            {{ $slot }}
        </main>
    </div>
</body>
</html>
