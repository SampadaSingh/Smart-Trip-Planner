{{-- Saves through the existing admin.geographic.destinations.* routes and DestinationRequest validation. --}}
@php($d = $destination)
<form method="POST" action="{{ $d ? route('admin.geographic.destinations.update', $d) : route('admin.geographic.destinations.store') }}" class="admin-form" data-modal-form>
    @csrf
    @if ($d) @method('PUT') @endif
    <div class="admin-modal-body">
        <fieldset class="admin-fieldset">
            <legend>Basics</legend>
            <div class="admin-form-grid">
                <x-admin.field name="name" label="Destination name" :value="$d?->name" required maxlength="150" wide />
                <x-admin.field name="destination_type" label="Type">
                    <select id="field-destination_type" name="destination_type">
                        @foreach (\App\Models\Destination::DESTINATION_TYPES as $type)
                            <option value="{{ $type }}" @selected(old('destination_type', $d?->destination_type ?? 'city') === $type)>{{ ucfirst(str_replace('_', ' ', $type)) }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <x-admin.field name="parent_id" label="Parent destination" id="field-parent">
                    <x-destination-picker id="field-parent" name="parent_id" :value="old('parent_id', $d?->parent_id)" empty-label="Top-level / none" include-inactive :exclude="$d?->id" />
                </x-admin.field>
                <x-admin.field name="status" label="Lifecycle state">
                    <select id="field-status" name="status">
                        @foreach (\App\Models\Destination::STATUSES as $status)
                            <option value="{{ $status }}" @selected(old('status', $d?->status ?? 'active') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <x-admin.field name="is_active" label="Visible to travelers">
                    <select id="field-is_active" name="is_active">
                        <option value="1" @selected((string) old('is_active', $d ? (int) $d->is_active : 1) === '1')>Visible</option>
                        <option value="0" @selected((string) old('is_active', $d ? (int) $d->is_active : 1) === '0')>Hidden</option>
                    </select>
                </x-admin.field>
            </div>
        </fieldset>

        <fieldset class="admin-fieldset">
            <legend>Location</legend>
            <div class="admin-form-grid admin-form-grid-3">
                <x-admin.field name="province" label="Province" :value="$d?->province" maxlength="120" />
                <x-admin.field name="district" label="District" :value="$d?->district" maxlength="120" />
                <x-admin.field name="municipality" label="Municipality" :value="$d?->municipality" maxlength="150" />
                <x-admin.field name="latitude" label="Latitude" type="number" step="any" :value="$d?->latitude" />
                <x-admin.field name="longitude" label="Longitude" type="number" step="any" :value="$d?->longitude" />
                <x-admin.field name="country_code" label="Country code" :value="$d?->country_code ?? 'NP'" required maxlength="2" />
            </div>
            <label class="admin-check"><input type="checkbox" name="confirm_outside_nepal" value="1" @checked(old('confirm_outside_nepal'))> Coordinates are intentionally outside Nepal's border</label>
        </fieldset>

        <fieldset class="admin-fieldset">
            <legend>Description</legend>
            <x-admin.field name="description" label="Description" wide>
                <textarea id="field-description" name="description" rows="3" maxlength="10000">{{ old('description', $d?->description) }}</textarea>
            </x-admin.field>
            <x-admin.field name="best_season_notes" label="Best season & local notes" wide>
                <textarea id="field-best_season_notes" name="best_season_notes" rows="2" maxlength="2000">{{ old('best_season_notes', $d?->best_season_notes) }}</textarea>
            </x-admin.field>
        </fieldset>

        <details class="admin-disclosure">
            <summary>Sources, identifiers &amp; bounding box</summary>
            <div class="admin-form-grid">
                <x-admin.field name="canonical_name" label="Canonical / official name" :value="$d?->canonical_name" maxlength="180" />
                <x-admin.field name="official_website" label="Official website" type="url" :value="$d?->official_website" maxlength="500" />
                <x-admin.field name="authority_reference" label="NTB / local authority ref" :value="$d?->authority_reference" maxlength="255" />
                <x-admin.field name="wikidata_id" label="Wikidata ID" :value="$d?->wikidata_id" placeholder="Q3037" maxlength="32" />
                <x-admin.field name="geonames_id" label="GeoNames ID" type="number" min="1" :value="$d?->geonames_id" />
                <x-admin.field name="verification_source" label="Verification source" :value="$d?->verification_source" maxlength="255" />
                <x-admin.field name="source_url" label="Source URL" type="url" :value="$d?->source_url" maxlength="500" />
                <x-admin.field name="source_license" label="Source license" :value="$d?->source_license" maxlength="120" />
                @foreach (['bbox_south' => 'BBox south', 'bbox_west' => 'BBox west', 'bbox_north' => 'BBox north', 'bbox_east' => 'BBox east'] as $field => $text)
                    <x-admin.field :name="$field" :label="$text" type="number" step="any" :value="$d?->$field" />
                @endforeach
            </div>
        </details>
    </div>
    <x-admin.modal-footer :in-modal="$inModal" :back-url="$backUrl" :submit="$d ? 'Save changes' : 'Add destination'" />
</form>
