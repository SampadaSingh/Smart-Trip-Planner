@props(['href' => '/', 'light' => false])

<a {{ $attributes->class(['brand-mark', 'brand-mark-light' => $light]) }} href="{{ $href }}" aria-label="Smart Itinerary Planner home">
    <span class="brand-symbol" aria-hidden="true">S</span>
    <span class="brand-copy">Smart <strong>Itinerary Planner</strong></span>
</a>
