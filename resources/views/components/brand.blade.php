@props(['href' => '/', 'light' => false])

<a {{ $attributes->class(['brand-mark', 'brand-mark-light' => $light]) }} href="{{ $href }}" aria-label="Smart Trip Planner home">
    <span class="brand-symbol" aria-hidden="true"><x-application-logo class="size-6" style="--logo-snow: var(--color-brand)" /></span>
    <span class="brand-copy">Smart <strong>Trip Planner</strong></span>
</a>
