@php
    $selectedDestinations = array_values((array) old('destination_ids', [$prefill['destination_id'] ?? null])) ?: [null];
    $selectedTagIds = old('interest_tag_ids', array_keys($selectedInterests));
    $selectedModeIds = array_map('strval', old('transport_mode_ids', $selectedModes));
    $transportLabels = ['public-bus' => 'Bus', 'sumo-jeep' => 'Sumo / jeep', 'kathmandu-day-taxi' => 'Taxi', 'private-car' => 'Private car', 'motorcycle-scooter' => 'Bike / scooter', 'bicycle' => 'Bicycle', 'walking' => 'Walking'];
@endphp
<div class="mx-auto max-w-6xl" data-guided-trip>
    <div class="mb-8 border-b border-line pb-7 sm:mb-10">
        <a href="{{ route('traveler.trips.index') }}" class="text-sm font-medium text-brand hover:underline">← My trips</a>
        <p class="mt-7 text-xs font-semibold uppercase tracking-[0.18em] text-brand">A new journey</p>
        <h1 class="mt-2 text-3xl font-semibold tracking-tight text-brand-deep sm:text-5xl">Create your trip</h1>
        <p class="mt-3 max-w-2xl text-base text-muted">A few choices are all we need to shape a practical itinerary. You can explore places and refine the plan after creating your trip.</p>
    </div>
    @if($errors->any())
        <div class="mb-8 rounded-xl border border-error bg-red-50 p-4 text-sm text-error" role="alert" tabindex="-1" data-trip-errors>
            <p class="font-semibold">Please check the highlighted details.</p>
            <ul class="mt-2 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    <form method="POST" action="{{ route('traveler.trips.store') }}" data-trip-editor data-guided-form data-max-days="{{ config('planner.max_days') }}" novalidate class="grid min-w-0 gap-8 lg:grid-cols-[minmax(0,1fr)_17rem] lg:gap-12">
        @csrf
        <input type="hidden" name="guided_create" value="1">
        <div class="min-w-0">
            <nav class="mb-8 grid grid-cols-3 gap-1 border-b border-line pb-4 text-[11px] font-semibold sm:flex sm:gap-5 sm:text-sm" aria-label="Trip form steps">
                <button type="button" class="min-h-12 min-w-0 rounded-full bg-brand px-2 leading-tight text-white sm:px-4" data-step-link="0" aria-current="step">1 · Places</button>
                <button type="button" class="min-h-12 min-w-0 rounded-full px-2 leading-tight text-muted sm:px-4" data-step-link="1">2 · Dates &amp; people</button>
                <button type="button" class="min-h-12 min-w-0 rounded-full px-2 leading-tight text-muted sm:px-4" data-step-link="2">3 · Your style</button>
            </nav>

            <section data-trip-step="0" aria-labelledby="step-places-title" class="space-y-7">
                <div><p class="text-xs font-semibold uppercase tracking-widest text-sky">Step 01 / 03</p><h2 id="step-places-title" class="mt-1 text-2xl font-semibold text-brand-deep">Where are you going?</h2><p class="mt-2 text-sm text-muted">Search a destination and choose real locations for the route. Coordinates stay behind the scenes.</p></div>
                <div class="form-field"><label for="title">Trip name</label><input id="title" name="title" type="text" maxlength="180" value="{{ old('title') }}" placeholder="Leave blank to use the destination">@error('title')<p class="text-sm text-error">{{ $message }}</p>@enderror</div>
                <div class="form-field"><label for="description">Description (optional)</label><textarea id="description" name="description" rows="3" maxlength="2000">{{ old('description') }}</textarea>@error('description')<p class="text-sm text-error">{{ $message }}</p>@enderror</div>
                <fieldset data-destination-search aria-describedby="destination-help">
                    <legend class="text-sm font-medium text-ink">Destinations <span class="text-error" aria-label="required">*</span></legend>
                    <p id="destination-help" class="mb-3 text-xs text-muted">Choose from the search suggestions. Add more places and use the arrows to set the order you visit them.</p>
                    <div data-editor-list="destinations" class="space-y-3">@foreach($selectedDestinations as $id) @include('traveler.trips.destination-row', ['destinationId' => $id]) @endforeach</div>
                    <template data-editor-template="destinations">@include('traveler.trips.destination-row', ['destinationId' => null])</template>
                    <button class="button button-outline button-small mt-3" type="button" data-editor-add="destinations">Add destination</button>
                    @error('destination_ids')<p class="mt-2 text-sm text-error">{{ $message }}</p>@enderror
                </fieldset>
                <div>@include('traveler.trips.location-field', ['prefix'=>'start', 'label'=>'Starting'])</div>
                <div class="border-t border-line pt-6">
                    <div class="form-field"><label for="route_type">Ending location</label><select id="route_type" name="route_type"><option value="open" @selected(old('route_type', 'open') === 'open')>Finish at the last place or choose a different location</option><option value="return_to_start" @selected(old('route_type') === 'return_to_start')>Return to my starting location</option></select></div>
                    <p class="mt-2 text-xs text-muted" data-return-end-hint @unless(old('route_type') === 'return_to_start') hidden @endunless>The route will return to your starting location.</p>
                    <div class="mt-5">@include('traveler.trips.location-field', ['prefix'=>'end', 'label'=>'Ending'])</div>
                </div>
            </section>

            <section data-trip-step="1" aria-labelledby="step-dates-title" class="space-y-7">
                <div><p class="text-xs font-semibold uppercase tracking-widest text-sky">Step 02 / 03</p><h2 id="step-dates-title" class="mt-1 text-2xl font-semibold text-brand-deep">When, and with whom?</h2><p class="mt-2 text-sm text-muted">Set the time you actually have each day. A trip can be up to {{ config('planner.max_days') }} calendar days.</p></div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="form-field"><label for="start_date">Departure date <span class="text-error">*</span></label><input id="start_date" name="start_date" type="date" value="{{ old('start_date', $prefill['start_date'] ?? '') }}" required @if($errors->has('start_date')) aria-invalid="true" @endif>@error('start_date')<p class="text-sm text-error">{{ $message }}</p>@enderror</div>
                    <div class="form-field"><label for="end_date">Return date <span class="text-error">*</span></label><input id="end_date" name="end_date" type="date" value="{{ old('end_date', $prefill['end_date'] ?? '') }}" required @if($errors->has('end_date')) aria-invalid="true" @endif>@error('end_date')<p class="text-sm text-error">{{ $message }}</p>@enderror</div>
                </div>
                <p class="rounded-lg bg-ice px-4 py-3 text-sm text-brand-deep" data-trip-duration aria-live="polite">Select dates to see your trip length.</p>
                <div class="border-t border-line pt-6"><h3 class="font-semibold text-brand-deep">Daily available hours <span class="text-error">*</span></h3><p class="mt-1 text-sm text-muted">Sightseeing and travel will be scheduled inside this window.</p><div class="mt-4 grid gap-5 sm:grid-cols-2">
                    @foreach(['daily_start_time'=>'Start time','daily_end_time'=>'End time'] as $name=>$label)<div class="form-field"><label for="{{ $name }}">{{ $label }}</label><input id="{{ $name }}" type="time" name="{{ $name }}" value="{{ old($name, $name === 'daily_start_time' ? '08:00' : '18:00') }}" required @if($errors->has($name)) aria-invalid="true" @endif>@error($name)<p class="text-sm text-error">{{ $message }}</p>@enderror</div>@endforeach
                </div></div>
                <div class="grid gap-5 border-t border-line pt-6 sm:grid-cols-2">
                    <div class="form-field"><label for="budget_amount">Total budget <span class="text-error">*</span></label><div class="flex items-center rounded-lg border border-line bg-white pl-4"><span class="font-semibold text-brand">NPR</span><input id="budget_amount" name="budget_amount" type="number" min="1" max="1000000" step="0.01" value="{{ old('budget_amount') }}" placeholder="e.g. 25000" required class="!border-0" @if($errors->has('budget_amount')) aria-invalid="true" @endif></div>@error('budget_amount')<p class="text-sm text-error">{{ $message }}</p>@enderror</div>
                    <div class="form-field"><label for="traveler_count">Number of travellers <span class="text-error">*</span></label><input id="traveler_count" name="traveler_count" type="number" min="1" max="100" value="{{ old('traveler_count', $prefill['traveler_count'] ?? 1) }}" required @if($errors->has('traveler_count')) aria-invalid="true" @endif>@error('traveler_count')<p class="text-sm text-error">{{ $message }}</p>@enderror</div>
                </div>
                <fieldset><legend class="font-semibold text-brand-deep">Traveller type <span class="text-error">*</span></legend><div class="mt-3 flex flex-wrap gap-2">@foreach(['solo'=>'Solo','couple'=>'Couple','friends'=>'Friends','family'=>'Family','group'=>'Group'] as $value=>$label)<label class="cursor-pointer"><input type="radio" name="traveler_type" value="{{ $value }}" class="peer sr-only" @checked(old('traveler_type', 'solo') === $value) required><span class="inline-flex min-h-11 items-center rounded-full border border-line px-4 text-sm peer-checked:border-brand peer-checked:bg-sage peer-checked:text-brand-deep peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand">{{ $label }}</span></label>@endforeach</div>@error('traveler_type')<p class="mt-2 text-sm text-error">{{ $message }}</p>@enderror</fieldset>
            </section>

            <section data-trip-step="2" aria-labelledby="step-style-title" class="space-y-7">
                <div><p class="text-xs font-semibold uppercase tracking-widest text-sky">Step 03 / 03</p><h2 id="step-style-title" class="mt-1 text-2xl font-semibold text-brand-deep">Make it your kind of trip</h2><p class="mt-2 text-sm text-muted">Interests shape attraction ranking. Transport costs and travel times use the planning mode you choose.</p></div>
                <fieldset><legend class="font-semibold text-brand-deep">Interests <span class="text-error">*</span></legend><p class="mt-1 text-sm text-muted">Choose at least one.</p><div class="mt-4 flex flex-wrap gap-2">@forelse($interests as $tag)<label class="cursor-pointer"><input type="checkbox" name="interest_tag_ids[]" value="{{ $tag->id }}" class="peer sr-only" @checked(in_array((string) $tag->id, array_map('strval', $selectedTagIds), true))><span class="inline-flex min-h-11 items-center rounded-full border border-line px-4 text-sm peer-checked:border-brand peer-checked:bg-sage peer-checked:text-brand-deep peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand">{{ $tag->name }}</span></label>@empty<p class="text-sm text-warning">No interests are available yet. Ask an administrator to add interest tags.</p>@endforelse</div>@error('interests')<p class="mt-2 text-sm text-error">{{ $message }}</p>@enderror</fieldset>
                <fieldset class="border-t border-line pt-6"><legend class="font-semibold text-brand-deep">Preferred transport modes <span class="text-error">*</span></legend><p class="mt-1 text-sm text-muted">Choose any you would consider, then mark one to plan this itinerary. Other choices stay saved for later changes.</p><div class="mt-4 grid gap-3 sm:grid-cols-2" data-transport-choices>
                    @foreach($transportLabels as $code=>$label)
                        @php($mode = $modes->firstWhere('mode_code', $code))
                        @if($mode)<div class="flex min-w-0 items-center justify-between gap-2 rounded-xl border border-line px-3 py-3 has-checked:border-brand has-checked:bg-sage"><label class="flex min-w-0 cursor-pointer items-center gap-2 text-sm"><input type="checkbox" name="transport_mode_ids[]" value="{{ $mode->id }}" @checked(in_array((string) $mode->id, $selectedModeIds, true))><span>{{ $label }}</span></label><label class="flex shrink-0 items-center gap-1 text-xs text-brand-deep"><input type="radio" name="primary_transport_mode_id" value="{{ $mode->id }}" @checked((string) old('primary_transport_mode_id', count($selectedModeIds) === 1 ? $selectedModeIds[0] : '') === (string) $mode->id) @disabled(! in_array((string) $mode->id, $selectedModeIds, true))><span>Plan with this</span></label></div>@endif
                    @endforeach
                </div>@error('transport_mode_ids')<p class="mt-2 text-sm text-error">{{ $message }}</p>@enderror @error('primary_transport_mode_id')<p class="mt-2 text-sm text-error">{{ $message }}</p>@enderror<p class="mt-3 text-xs text-muted">Driving modes use OSRM roads. Walking, bicycle, scooter and bus distances and times are estimates; bus service is not verified.</p></fieldset>
                <div class="border-t border-line pt-6"><label class="flex cursor-pointer items-center gap-3 font-semibold text-brand-deep"><input type="checkbox" name="rest_days_enabled" value="1" data-rest-enabled @checked(old('rest_days_enabled') == '1')><span>Include rest days</span></label><p class="mt-1 text-sm text-muted">Rest dates have no regular sightseeing stops. Light activities are not currently scheduled.</p><div class="mt-4" data-rest-section @unless(old('rest_days_enabled')) hidden @endunless><p class="mb-3 text-sm font-medium">Choose dates within your trip:</p><div class="flex flex-wrap gap-2" data-rest-dates data-initial-rest="{{ json_encode(old('rest_days', [])) }}"></div><p class="mt-3 text-sm text-muted" data-rest-summary aria-live="polite"></p></div>@error('rest_days')<p class="mt-2 text-sm text-error">{{ $message }}</p>@enderror</div>
            </section>

            <div class="mt-10 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-6"><button type="button" class="button button-outline" data-trip-back hidden>← Back</button><span class="hidden sm:block"></span><button type="button" class="button button-primary" data-trip-next hidden>Continue →</button><button type="submit" class="button button-primary" data-trip-submit>Create trip</button><button type="submit" class="text-link" name="save_draft" value="1" formnovalidate>Save as draft</button></div>
        </div>
        <aside class="min-w-0 lg:sticky lg:top-8 lg:self-start" aria-label="Trip summary"><div class="border-l-4 border-brand bg-sage p-5 sm:p-6"><p class="text-xs font-semibold uppercase tracking-widest text-brand">Your trip at a glance</p><p class="mt-4 text-lg font-semibold text-brand-deep" data-summary-destination>Choose a destination</p><dl class="mt-5 space-y-3 text-sm"><div class="flex justify-between gap-3 border-t border-line pt-3"><dt>Trip length</dt><dd class="font-semibold tabular-nums" data-summary-days>—</dd></div><div class="flex justify-between gap-3 border-t border-line pt-3"><dt>Rest days</dt><dd class="font-semibold tabular-nums" data-summary-rest>0</dd></div><div class="flex justify-between gap-3 border-t border-line pt-3"><dt>Budget</dt><dd class="font-semibold tabular-nums" data-summary-budget>—</dd></div></dl><p class="mt-6 text-xs leading-5 text-muted">Your trip will be saved first. You can add places, see them on the map and generate the itinerary from the trip page. A draft only needs dates.</p></div></aside>
    </form>
</div>
