@props(['name', 'label', 'id' => null, 'type' => 'text', 'value' => null, 'hint' => null, 'wide' => false])
{{-- Labelled modal form field. A slot replaces the default input (selects, textareas, pickers). --}}
@php($id ??= 'field-'.str_replace(['[', ']', '.'], '-', $name))
@php($errorKey = str_replace(['[', ']'], ['.', ''], $name))
<div @class(['admin-field', 'is-wide' => $wide]) data-field="{{ $errorKey }}">
    <label for="{{ $id }}">{{ $label }}</label>
    @if (trim($slot) !== '')
        {{ $slot }}
    @else
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($errorKey, $value) }}" @error($errorKey) aria-invalid="true" @enderror {{ $attributes }}>
    @endif
    @if ($hint)<p class="admin-field-hint">{{ $hint }}</p>@endif
    @error($errorKey)<p class="admin-field-error">{{ $message }}</p>@enderror
</div>
