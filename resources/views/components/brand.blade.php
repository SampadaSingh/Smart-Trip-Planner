@props(['href' => '/'])

<a {{ $attributes->class(['brand-mark']) }} href="{{ $href }}" aria-label="Smart Trip Planner home">
    <span class="brand-symbol" aria-hidden="true"><x-application-logo /></span>
    <span class="brand-copy">Smart <strong>Trip Planner</strong></span>
</a>
