{{-- Quick edit of core fields through the existing admin.geographic.attractions.update route.
     Fields left out (hours, interests, fees, evidence) are not submitted and stay unchanged. --}}
<form method="POST" action="{{ route('admin.geographic.attractions.update', $place) }}" class="admin-form" data-modal-form>
    @csrf
    @method('PUT')
    <div class="admin-modal-body">
        <fieldset class="admin-fieldset">
            <legend>Place</legend>
            <div class="admin-form-grid">
                <x-admin.field name="name" label="Name" :value="$place->name" required maxlength="180" wide />
                <x-admin.field name="local_name" label="Local name" :value="$place->local_name" maxlength="180" />
                <x-admin.field name="category_id" label="Category">
                    <select id="field-category_id" name="category_id">
                        <option value="">Uncategorized</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) old('category_id', $place->category_id) === (string) $category->id)>{{ $category->name }}{{ $category->is_active ? '' : ' (inactive)' }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <x-admin.field name="destination_id" label="Destination" id="field-destination">
                    <x-destination-picker id="field-destination" name="destination_id" :value="old('destination_id', $place->destination_id)" include-inactive required />
                </x-admin.field>
                <x-admin.field name="estimated_visit_minutes" label="Visit duration (minutes)" type="number" min="1" max="65535" :value="$place->estimated_visit_minutes" />
                <x-admin.field name="short_description" label="Short description" wide>
                    <textarea id="field-short_description" name="short_description" rows="2" maxlength="500">{{ old('short_description', $place->short_description) }}</textarea>
                </x-admin.field>
            </div>
        </fieldset>

        <fieldset class="admin-fieldset">
            <legend>Location</legend>
            <div class="admin-form-grid">
                <x-admin.field name="latitude" label="Latitude" type="number" step="any" :value="$place->latitude" />
                <x-admin.field name="longitude" label="Longitude" type="number" step="any" :value="$place->longitude" hint="Changing coordinates records them as administrator supplied." />
            </div>
            <label class="admin-check"><input type="checkbox" name="confirm_outside_nepal" value="1"> Coordinates are intentionally outside Nepal's border</label>
        </fieldset>

        <fieldset class="admin-fieldset">
            <legend>Review status</legend>
            <div class="admin-form-grid admin-form-grid-3">
                <x-admin.field name="verification_status" label="Verification">
                    <select id="field-verification_status" name="verification_status">
                        @foreach (['unverified' => 'Unverified', 'needs_review' => 'Needs review', 'verified' => 'Verified'] as $value => $text)
                            <option value="{{ $value }}" @selected(old('verification_status', $place->verification_status ?? 'unverified') === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <x-admin.field name="readiness_status" label="Readiness">
                    <select id="field-readiness_status" name="readiness_status">
                        @foreach (\App\Models\Attraction::READINESS_STATES as $state)
                            <option value="{{ $state }}" @selected(old('readiness_status', $place->readiness_status ?? 'draft') === $state)>{{ ucfirst(str_replace('_', ' ', $state)) }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <x-admin.field name="is_active" label="Visibility">
                    <select id="field-is_active" name="is_active">
                        <option value="1" @selected((string) old('is_active', (int) $place->is_active) === '1')>Active</option>
                        <option value="0" @selected((string) old('is_active', (int) $place->is_active) === '0')>Inactive</option>
                    </select>
                </x-admin.field>
            </div>
        </fieldset>
        <p class="admin-note"><x-admin.icon name="info" size="14" /><span>Opening hours, interests, fees and evidence notes are edited in the <a class="admin-link" href="{{ route('admin.geographic.attractions.edit', $place) }}">full planning editor</a>. Your edits are protected during OSM synchronization.</span></p>
    </div>
    <x-admin.modal-footer :in-modal="$inModal" :back-url="$backUrl" submit="Save changes" />
</form>
