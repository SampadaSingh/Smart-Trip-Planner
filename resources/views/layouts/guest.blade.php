{{-- Login, registration and password pages: one short form in a centred card. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} | Smart Trip Planner</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="auth-page">
    <header><x-brand :href="route('landing')" /></header>
    <main class="auth-card">
        <h1>{{ $title }}</h1>
        @if($intro)<p class="auth-card__intro">{{ $intro }}</p>@endif
        {{ $slot }}
    </main>
</body>
</html>
