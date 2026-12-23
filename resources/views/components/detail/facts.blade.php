{{-- Icon, short value and a small label. The same fields show on every page, so gaps are visible. --}}
@props(['facts'])
<dl {{ $attributes->class('facts') }}>
    @foreach($facts as [$icon, $label, $value])
        <div>
            <x-planner-icon :name="$icon" />
            <dt>{{ $label }}</dt>
            <dd @class(['is-missing' => blank($value)])>{{ filled($value) ? $value : 'Not listed' }}</dd>
        </div>
    @endforeach
</dl>
