@php
    $allDestinations = $destinations ?? collect();
@endphp
<div class="profile-form-grid">
    @foreach(['name' => 'Destination name', 'canonical_name' => 'Canonical / official name', 'country_code' => 'Country code', 'province' => 'Province', 'district' => 'District', 'municipality' => 'Municipality', 'latitude' => 'Latitude', 'longitude' => 'Longitude', 'official_website' => 'Official website', 'authority_reference' => 'NTB / local authority ref', 'wikidata_id' => 'Wikidata ID (e.g. Q3037)', 'geonames_id' => 'GeoNames ID', 'verification_source' => 'Verification source', 'source_url' => 'Source URL', 'source_license' => 'Source license'] as $field => $label)
        <div class="form-field">
            <label for="{{ $prefix }}-{{ $field }}">{{ $label }}</label>
            <input id="{{ $prefix }}-{{ $field }}" name="{{ $field }}" value="{{ $destination?->$field ?? ($field === 'country_code' ? 'NP' : '') }}" @if(in_array($field, ['name', 'country_code'], true)) required @endif @if(in_array($field, ['latitude', 'longitude'], true)) type="number" step="any" @elseif($field === 'geonames_id') type="number" min="1" @else type="text" @endif>
        </div>
    @endforeach
    <div class="form-field">
        <label for="{{ $prefix }}-type">Destination type</label>
        <select id="{{ $prefix }}-type" name="destination_type">
            @foreach(\App\Models\Destination::DESTINATION_TYPES as $type)
                <option value="{{ $type }}" @selected(($destination?->destination_type ?? 'city') === $type)>{{ ucfirst(str_replace('_', ' ', $type)) }}</option>
            @endforeach
        </select>
    </div>
    <div class="form-field">
        <label for="{{ $prefix }}-parent">Parent destination</label>
        <select id="{{ $prefix }}-parent" name="parent_id">
            <option value="">Top-level / none</option>
            @foreach($allDestinations as $parentOption)
                @if(!$destination || $parentOption->id !== $destination->id)
                    <option value="{{ $parentOption->id }}" @selected((int) ($destination?->parent_id ?? 0) === $parentOption->id)>{{ $parentOption->name }} ({{ ucfirst(str_replace('_', ' ', $parentOption->destination_type)) }})</option>
                @endif
            @endforeach
        </select>
    </div>
    <div class="form-field">
        <label for="{{ $prefix }}-status">Lifecycle state</label>
        <select id="{{ $prefix }}-status" name="status">
            @foreach(\App\Models\Destination::STATUSES as $st)
                <option value="{{ $st }}" @selected(($destination?->status ?? 'active') === $st)>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
            @endforeach
        </select>
    </div>
    <div class="form-field">
        <label for="{{ $prefix }}-active">Visibility</label>
        <select id="{{ $prefix }}-active" name="is_active">
            <option value="1" @selected($destination?->is_active ?? true)>Active</option>
            <option value="0" @selected($destination && !$destination->is_active)>Inactive</option>
        </select>
    </div>
</div>
<div class="profile-form-grid">
    @foreach(['bbox_south' => 'BBox South', 'bbox_west' => 'BBox West', 'bbox_north' => 'BBox North', 'bbox_east' => 'BBox East'] as $bboxField => $bboxLabel)
        <div class="form-field">
            <label for="{{ $prefix }}-{{ $bboxField }}">{{ $bboxLabel }}</label>
            <input id="{{ $prefix }}-{{ $bboxField }}" name="{{ $bboxField }}" type="number" step="any" value="{{ $destination?->$bboxField }}">
        </div>
    @endforeach
</div>
<div class="form-field">
    <label for="{{ $prefix }}-description">Description</label>
    <textarea id="{{ $prefix }}-description" name="description" rows="3" maxlength="10000">{{ $destination?->description }}</textarea>
</div>
<div class="form-field">
    <label for="{{ $prefix }}-best-season">Best season &amp; local notes</label>
    <textarea id="{{ $prefix }}-best-season" name="best_season_notes" rows="2" maxlength="2000">{{ $destination?->best_season_notes }}</textarea>
</div>
