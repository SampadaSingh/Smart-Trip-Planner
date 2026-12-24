@php($hasCome = substr($day->itinerary_date, 0, 10) <= now($timezone)->toDateString())
<form method="POST" action="{{ route('traveler.itineraries.progress', [$trip, $version->id, $stop->id]) }}" class="mt-2 flex flex-wrap items-center gap-1" data-visit-progress>
    @csrf
    @if($stop->status === 'planned' || $stop->status === 'in_progress')
        @if($hasCome)
            @if($stop->status === 'planned')<button class="quiet-button" type="submit" name="status" value="in_progress">Start visit</button>@endif
            <button class="quiet-button" type="submit" name="status" value="completed">Mark done</button>
        @endif
        <button class="quiet-button" type="submit" name="status" value="skipped">Skip</button>
        @if($hasCome)
            <details class="w-full">
                <summary class="text-link">Enter actual times</summary>
                <label class="field-hint">Arrived <input type="time" name="actual_start"></label>
                <label class="field-hint">Left <input type="time" name="actual_end"></label>
            </details>
        @endif
    @else
        <button class="quiet-button" type="submit" name="status" value="planned">Undo</button>
    @endif
</form>
