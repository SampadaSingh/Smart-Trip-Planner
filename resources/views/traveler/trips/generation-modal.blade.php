<dialog class="generation-dialog" data-generation data-store-url="{{ route('traveler.itineraries.store', $trip) }}" data-revision="{{ $trip->input_revision }}" aria-labelledby="generation-title">
    <div class="generation-spinner" data-generation-spinner aria-hidden="true"></div>
    <h2 id="generation-title" data-generation-title>Creating your itinerary</h2>
    <p data-generation-message role="status" aria-live="polite"></p>
    <ol class="generation-steps" data-generation-steps>
        @foreach(['Preparing your itinerary', 'Finding suitable destinations', 'Organizing daily schedules', 'Optimizing travel routes'] as $step)
            <li data-generation-step>{{ $step }}</li>
        @endforeach
    </ol>
    <div class="generation-actions">
        <button type="button" class="text-link" data-generation-cancel hidden>Cancel</button>
        <button type="button" class="button button-outline button-small" data-generation-close>Hide</button>
        <button type="button" class="button button-primary button-small" data-generation-retry hidden>Retry</button>
        <button type="button" class="button button-primary button-small" data-generation-reload hidden>Reload page</button>
    </div>
</dialog>
