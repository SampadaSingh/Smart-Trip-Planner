<nav class="admin-tabs" aria-label="Package sections">
    @foreach (['admin.trekking-packages.index' => 'Trek routes', 'admin.travel-packages.index' => 'Imported packages', 'admin.travel-packages.imports' => 'Import history'] as $name => $label)
        <a href="{{ route($name) }}" @if (request()->routeIs($name)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
