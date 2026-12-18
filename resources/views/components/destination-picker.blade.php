@props([
    'name',
    'value' => null,
    'id' => null,
    'required' => false,
    'placeholder' => 'Search a city, town or village…',
    'emptyLabel' => null,
    'includeInactive' => false,
    'exclude' => null,
    'describedby' => null,
    'invalid' => false,
    'ariaLabel' => null,
])
@php
    $selected = filled($value) ? \App\Models\Destination::with('parent:id,name')->find((int) $value) : null;
@endphp
{{-- Search-as-you-type destination field: the visible text input searches, the hidden input carries the id. --}}
<div {{ $attributes->merge(['class' => 'destination-picker relative']) }} data-destination-picker
     data-url="{{ route('api.destinations.lookup', $includeInactive ? ['include_inactive' => 1] : []) }}"
     @if($exclude) data-exclude="{{ $exclude }}" @endif
     @if($emptyLabel) data-empty-label="{{ $emptyLabel }}" @endif>
    <input type="text" @if($id) id="{{ $id }}" @endif data-picker-text value="{{ $selected?->name }}"
           placeholder="{{ $emptyLabel && ! $selected ? $emptyLabel : $placeholder }}" autocomplete="off" maxlength="120"
           role="combobox" aria-autocomplete="list" aria-expanded="false" @if($required) required @endif
           @if($ariaLabel) aria-label="{{ $ariaLabel }}" @endif @if($describedby) aria-describedby="{{ $describedby }}" @endif @if($invalid) aria-invalid="true" @endif>
    <input type="hidden" name="{{ $name }}" value="{{ $selected?->id }}" data-picker-value>
    <ul class="local-suggestions" role="listbox" data-picker-list hidden></ul>
</div>
