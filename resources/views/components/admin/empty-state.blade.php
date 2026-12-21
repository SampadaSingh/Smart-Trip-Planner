@props(['icon' => 'info', 'title' => null])
<div {{ $attributes->class('admin-empty') }}>
    <span class="admin-empty-icon"><x-admin.icon :name="$icon" size="20" /></span>
    @if ($title)<strong>{{ $title }}</strong>@endif
    <p>{{ $slot }}</p>
</div>
