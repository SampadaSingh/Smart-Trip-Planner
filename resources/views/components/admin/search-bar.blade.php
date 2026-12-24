@props(['action', 'value' => '', 'placeholder' => 'Search', 'label' => 'Search', 'clear' => false, 'clearUrl' => null])
{{-- Search box plus compact filters (slot). Filters submit with the form; pagination resets. --}}
<form method="GET" action="{{ $action }}" {{ $attributes->class('admin-toolbar') }} role="search" aria-label="{{ $label }}">
    <label class="admin-search">
        <span class="sr-only">{{ $label }}</span>
        <x-admin.icon name="search" size="16" />
        <input type="search" name="q" value="{{ $value }}" maxlength="120" placeholder="{{ $placeholder }}">
    </label>
    {{ $slot }}
    <button class="admin-btn admin-btn-secondary" type="submit">Apply</button>
    @if ($clear)<a class="admin-link" href="{{ $clearUrl ?? $action }}">Clear</a>@endif
</form>
