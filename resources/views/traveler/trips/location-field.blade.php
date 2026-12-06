<fieldset class="space-y-3" data-trip-location="{{ $prefix }}" data-geocode-url="{{ route('api.geocode.search') }}" @if($prefix === 'end' && old('route_type', $trip->route_type) === 'return_to_start') hidden disabled @endif>
    <legend class="font-semibold">{{ $label }} location</legend>
    <div class="form-field"><label for="{{ $prefix }}_location_text">{{ $label }} address or place name @if($prefix === 'start' && !$trip->exists)<span class="text-error">*</span>@endif</label><input id="{{ $prefix }}_location_text" name="{{ $prefix }}_location_text" data-location-label maxlength="180" value="{{ old($prefix.'_location_text', $trip->{$prefix.'_location_text'}) }}" aria-describedby="{{ $prefix }}-location-status" autocomplete="off" @if($prefix === 'start' && !$trip->exists) required @endif @if($errors->has($prefix.'_location_text') || $errors->has($prefix.'_latitude')) aria-invalid="true" @endif></div>
    <input type="hidden" name="{{ $prefix }}_latitude" data-location-latitude value="{{ old($prefix.'_latitude', $trip->{$prefix.'_latitude'}) }}">
    <input type="hidden" name="{{ $prefix }}_longitude" data-location-longitude value="{{ old($prefix.'_longitude', $trip->{$prefix.'_longitude'}) }}">
    <button type="button" class="button button-outline button-small" data-location-find>Find {{ strtolower($label) }} location</button>
    <p id="{{ $prefix }}-location-status" data-location-status role="status" class="field-hint">{{ $trip->{$prefix.'_latitude'} !== null ? 'Saved location resolved. Search again to change it.' : 'Enter a place, search, and select a readable result.' }}</p>
    <ul data-location-suggestions class="space-y-2" aria-label="{{ $label }} location results"></ul>
    @error($prefix.'_latitude')<p class="text-sm text-error">{{ $message }}</p>@enderror
</fieldset>
