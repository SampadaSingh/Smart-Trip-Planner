@props(['href' => '/', 'light' => false])

<a {{ $attributes->class(['brand-mark', 'brand-mark-light' => $light]) }} href="{{ $href }}" aria-label="Smart Trip Planner home">
    <span class="brand-symbol" aria-hidden="true">
        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
            <path d="M9 6V3h6v3" />
            <rect x="5" y="6" width="14" height="14" rx="2" fill="currentColor" stroke="none" />
            <path d="M9 9v8M15 9v8" stroke="var(--color-brand, #167c68)" stroke-width="1.5" />
            <path d="M8 20v1M16 20v1" stroke-width="2.4" />
        </svg>
    </span>
    <span class="brand-copy">Smart <strong>Trip Planner</strong></span>
</a>
