<details class="workspace-calendar" data-workspace-calendar>
    <summary><x-planner-icon name="calendar" /><span>{{ $calendar['label'] }}</span><span class="calendar-toggle-label">Calendar</span></summary>
    <div class="calendar-popover">
        <div class="calendar-heading"><button type="button" data-calendar-prev aria-label="Previous month">←</button><h2 data-calendar-month></h2><button type="button" data-calendar-next aria-label="Next month">→</button></div>
        <div class="calendar-weekdays" aria-hidden="true">@foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $day)<span>{{ $day }}</span>@endforeach</div>
        <div class="calendar-grid" data-calendar-grid aria-label="Travel calendar"></div>
        <div class="calendar-legend"><span>● Today</span><span>● Trip days</span><button type="button" data-calendar-today>Today</button></div>
        <h3 data-calendar-date aria-live="polite"></h3>
        <div class="calendar-agenda" data-calendar-agenda></div>
    </div>
    <script type="application/json" data-calendar-config>{!! json_encode($calendar, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
</details>
