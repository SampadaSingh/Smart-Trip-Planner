@extends('layouts.admin')

@section('title', 'Settings')

@section('content')
    <header class="admin-page-header">
        <div>
            <p class="eyebrow">Configuration</p>
            <h1>Settings</h1>
            <p>Application settings come from the server's configuration files and environment. They are shown read-only; secrets are never displayed or editable in the browser.</p>
        </div>
    </header>

    <div class="admin-grid admin-grid-2">
        @foreach ($groups as $title => $values)
            <section class="admin-card" aria-labelledby="settings-{{ \Illuminate\Support\Str::slug($title) }}">
                <h2 id="settings-{{ \Illuminate\Support\Str::slug($title) }}">{{ $title }}</h2>
                <dl class="admin-defs">
                    @foreach ($values as $name => $value)<dt>{{ $name }}</dt><dd>{{ $value === null || $value === '' ? 'Not set' : $value }}</dd>@endforeach
                </dl>
            </section>
        @endforeach
    </div>

    <section class="admin-card" aria-labelledby="references-heading">
        <h2 id="references-heading">Editable planning references</h2>
        <p class="admin-hint">These catalog reference lists are stored in the database and can be edited with the existing reference tools.</p>
        <nav class="admin-quick-links" aria-label="Planning references">
            <a href="{{ route('admin.geographic.references.index', 'categories') }}">Attraction categories</a>
            <a href="{{ route('admin.geographic.references.index', 'interests') }}">Interest tags</a>
            <a href="{{ route('admin.geographic.references.index', 'transport-modes') }}">Transport modes</a>
            <a href="{{ route('admin.geographic.references.index', 'transport-rates') }}">Transport rates</a>
        </nav>
    </section>
@endsection
