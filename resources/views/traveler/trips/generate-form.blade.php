<form method="POST" action="{{ route('traveler.itineraries.store', $trip) }}" data-generate>
    @csrf
    <input type="hidden" name="input_revision" value="{{ $trip->input_revision }}">
    <input type="hidden" name="generation_head" value="{{ $head }}">
    <input type="hidden" name="idempotency_key" value="{{ Illuminate\Support\Str::uuid() }}">
    <button type="submit" class="button button-primary">{{ $label ?? 'Generate itinerary' }}</button>
</form>
