@props(['href', 'icon', 'label', 'modal' => true, 'title' => null, 'size' => 'md'])
{{-- Icon-only row action. Opens a modal fragment; the href is the full-page fallback. --}}
<a href="{{ $href }}" {{ $attributes->class('admin-icon-button') }} @if ($modal) data-modal-url="{{ $href }}" data-modal-size="{{ $size }}" data-modal-title="{{ $title ?? $label }}" @endif aria-label="{{ $label }}" title="{{ $label }}"><x-admin.icon :name="$icon" size="16" /></a>
