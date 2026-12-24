@props(['label', 'value', 'icon', 'tone' => 'green', 'note' => null, 'metric' => null, 'href' => null])
<article {{ $attributes->class(['admin-stat', 'admin-tone-'.$tone]) }} @if ($metric) data-metric="{{ $metric }}" @endif>
    <div class="admin-stat-top">
        <span class="admin-stat-label">{{ $label }}</span>
        <span class="admin-stat-icon"><x-admin.icon :name="$icon" size="20" /></span>
    </div>
    <strong>{{ is_numeric($value) ? number_format($value) : $value }}</strong>
    @if ($note || $href)
        <span class="admin-stat-note">
            @if ($href)<a href="{{ $href }}">{{ $note ?? 'View' }}</a>@else{{ $note }}@endif
        </span>
    @endif
</article>
