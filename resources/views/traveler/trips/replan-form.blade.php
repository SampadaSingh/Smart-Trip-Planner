@php
    $zoneNow = now($timezone);
    $dates = $days->map(fn ($day) => substr($day->itinerary_date, 0, 10));
    $defaultDate = old('date', $dates->contains($zoneNow->toDateString()) ? $zoneNow->toDateString() : $dates->first());
    $places = $days->flatMap(fn ($day) => collect($stops->get($day->id, []))->where('stop_type', 'attraction'))->whereNotNull('attraction_id');
@endphp
<details class="dashboard-section mb-4" id="replan" @if($errors->hasAny(['replan', 'type', 'date', 'time', 'minutes', 'stop', 'location'])) open @endif>
    <summary class="cursor-pointer font-semibold">Something changed? Replan the rest of the trip</summary>
    <p class="field-hint mt-2">Visits you started or finished stay as they are. You see the revised plan before anything changes.</p>
    <form class="mt-3 grid items-end gap-3 sm:grid-cols-2" method="POST" action="{{ route('traveler.itineraries.replan', [$trip, $version->id]) }}">
        @csrf
        <input type="hidden" name="input_revision" value="{{ $trip->input_revision }}">
        <input type="hidden" name="generation_head" value="{{ $latest }}">
        <label class="form-field">What happened
            <select name="type" required>@foreach(App\Services\Planning\ItineraryReplanning::TYPES as $key => $text)<option value="{{ $key }}" @selected(old('type') === $key)>{{ $text }}</option>@endforeach</select>
        </label>
        <label class="form-field">Place concerned <span class="field-hint">The place you are at, closed or skipped</span>
            <select name="stop"><option value="">None</option>@foreach($places as $stop)@if($stop->status !== 'skipped')<option value="place-{{ $stop->attraction_id }}" @selected(old('stop') === 'place-'.$stop->attraction_id)>{{ $stop->title_override }}</option>@endif @endforeach</select>
        </label>
        <label class="form-field">Day
            <select name="date" required>@foreach($days as $day)@php($date = substr($day->itinerary_date, 0, 10))<option value="{{ $date }}" @selected($defaultDate === $date)>Day {{ $day->day_number }} · {{ Carbon\CarbonImmutable::parse($date)->format('D, M j') }}</option>@endforeach</select>
        </label>
        <label class="form-field">Time now
            <input type="time" name="time" value="{{ old('time', $zoneNow->format('H:i')) }}" required>
        </label>
        <label class="form-field">Minutes <span class="field-hint">Lost, or still needed at this place (0 if leaving now)</span>
            <input type="number" name="minutes" min="0" max="1440" value="{{ old('minutes') }}">
        </label>
        <label class="form-field">Where you are now <span class="field-hint">Your report, not GPS</span>
            <select name="location"><option value="">At my last visit or start point</option>@foreach($places as $stop)<option value="place-{{ $stop->attraction_id }}" @selected(old('location') === 'place-'.$stop->attraction_id)>{{ $stop->title_override }}</option>@endforeach</select>
        </label>
        <label class="form-field sm:col-span-2">Note <span class="field-hint">Optional</span>
            <input type="text" name="note" maxlength="500" value="{{ old('note') }}">
        </label>
        <div class="sm:col-span-2"><button class="button button-primary button-small" type="submit">Show revised plan</button></div>
    </form>
</details>
