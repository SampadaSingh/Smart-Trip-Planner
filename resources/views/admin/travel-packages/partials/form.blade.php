<form method="POST" action="{{ route('admin.travel-packages.update', $package) }}" class="admin-form" data-modal-form>
    @csrf
    @method('PUT')
    <div class="admin-modal-body">
        <fieldset class="admin-fieldset">
            <legend>Package</legend>
            <div class="admin-form-grid admin-form-grid-3">
                <x-admin.field name="name" label="Name" :value="$package->name" required maxlength="200" wide />
                <x-admin.field name="package_type" label="Type">
                    <select id="field-package_type" name="package_type">@foreach (\App\Models\TravelPackage::TYPES as $value => $label)<option value="{{ $value }}" @selected(old('package_type', $package->package_type) === $value)>{{ $label }}</option>@endforeach</select>
                </x-admin.field>
                <x-admin.field name="region" label="Region" :value="$package->region" maxlength="120" />
                <x-admin.field name="difficulty" label="Difficulty" :hint="$package->difficulty_label ? 'Published as '.$package->difficulty_label : null">
                    <select id="field-difficulty" name="difficulty"><option value="">Not stated</option>@foreach (['easy', 'moderate', 'hard'] as $value)<option value="{{ $value }}" @selected(old('difficulty', $package->difficulty) === $value)>{{ ucfirst($value) }}</option>@endforeach</select>
                </x-admin.field>
                <x-admin.field name="duration_days" label="Duration (days)" type="number" min="1" max="120" :value="$package->duration_days" />
                <x-admin.field name="max_altitude_m" label="Max altitude (m)" type="number" min="0" max="9000" :value="$package->max_altitude_m" />
                <x-admin.field name="linked_route_id" label="Supplements curated route">
                    <select id="field-linked_route_id" name="linked_route_id"><option value="">None</option>@foreach ($curatedRoutes as $id => $name)<option value="{{ $id }}" @selected((string) old('linked_route_id', $package->linked_route_id) === (string) $id)>{{ $name }}</option>@endforeach</select>
                </x-admin.field>
            </div>
            <x-admin.field name="description" label="Description" wide>
                <textarea id="field-description" name="description" rows="4" maxlength="5000">{{ old('description', $package->description) }}</textarea>
            </x-admin.field>
        </fieldset>
        <fieldset class="admin-fieldset">
            <legend>Practical details</legend>
            <div class="admin-form-grid">
                <x-admin.field name="best_season" label="Best season" :value="$package->best_season" maxlength="255" />
                <x-admin.field name="permit_notes" label="Permits" :value="$package->permit_notes" maxlength="255" />
                <x-admin.field name="accommodation_summary" label="Accommodation" :value="$package->accommodation_summary" maxlength="255" />
                <x-admin.field name="meals_summary" label="Meals" :value="$package->meals_summary" maxlength="255" />
                <x-admin.field name="transport_summary" label="Transport" :value="$package->transport_summary" maxlength="255" />
            </div>
        </fieldset>
        <p class="admin-note"><x-admin.icon name="info" size="14" /><span>Fields you change are kept on future imports. Price, itinerary, source and photo credits come from <a class="admin-link" href="{{ $package->source_url }}" target="_blank" rel="noopener noreferrer nofollow">the source page</a> and are not edited here.</span></p>
    </div>
    <x-admin.modal-footer :in-modal="$inModal" :back-url="$backUrl" submit="Save changes" />
</form>
