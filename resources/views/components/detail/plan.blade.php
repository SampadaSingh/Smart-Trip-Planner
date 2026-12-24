{{-- The day-by-day list. Beside the page it scrolls on its own; on small screens it is part of the page. --}}
@props(['count'])
<section class="detail-plan" aria-labelledby="itinerary-title" id="itinerary" data-accordion>
    <div class="plan-head">
        <h2 id="itinerary-title">Itinerary</h2>
        @if($count > 1)<button type="button" class="text-link" data-expand-all aria-expanded="false">Expand all</button>@endif
    </div>
    <div class="plan-scroll" tabindex="0" role="group" aria-labelledby="itinerary-title">{{ $slot }}</div>
</section>
