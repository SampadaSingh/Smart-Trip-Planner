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
@if(($canReplan ?? false) && $stop->attraction_id && substr($day->itinerary_date, 0, 10) === now($timezone)->toDateString() && in_array($stop->status, ['planned', 'in_progress'], true))
    <details class="mt-1" data-replan-here @if($stop->status === 'in_progress') open @endif>
        <summary class="text-link">Staying longer here?</summary>
        <form method="POST" action="{{ route('traveler.itineraries.replan', [$trip, $version->id]) }}" class="mt-1 flex flex-wrap items-center gap-1">
            @csrf
            <input type="hidden" name="input_revision" value="{{ $trip->input_revision }}">
            <input type="hidden" name="generation_head" value="{{ $latest }}">
            <input type="hidden" name="type" value="extra_visit_time">
            <input type="hidden" name="date" value="{{ substr($day->itinerary_date, 0, 10) }}">
            <input type="hidden" name="stop" value="place-{{ $stop->attraction_id }}">
            <span class="field-hint">Replan the rest of today, with more time:</span>
            @foreach([15, 30, 60] as $more)<button class="quiet-button" type="submit" name="minutes" value="{{ $more }}">+{{ \App\Support\Duration::text($more) }}</button>@endforeach
            <button class="quiet-button" type="submit" name="minutes" value="0">Leaving now</button>
        </form>
    </details>
@endif
