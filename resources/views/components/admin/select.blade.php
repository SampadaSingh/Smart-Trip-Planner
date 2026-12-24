@props(['name', 'label', 'options' => [], 'selected' => null, 'placeholder' => null])
{{-- Compact filter select: $options is value => label. --}}
<label class="admin-filter">
    <span class="sr-only">{{ $label }}</span>
    <select name="{{ $name }}" aria-label="{{ $label }}" {{ $attributes }}>
        @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach ($options as $value => $text)
            <option value="{{ $value }}" @selected((string) $selected === (string) $value)>{{ $text }}</option>
        @endforeach
    </select>
</label>
