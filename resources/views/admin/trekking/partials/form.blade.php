@php($t = $trek)
<form method="POST" action="{{ $t ? route('admin.trekking-packages.update', $t) : route('admin.trekking-packages.store') }}" class="admin-form" data-modal-form>
    @csrf
    @if ($t) @method('PUT') @endif
    <div class="admin-modal-body">
        <fieldset class="admin-fieldset">
            <legend>Package</legend>
            <div class="admin-form-grid admin-form-grid-3">
                <x-admin.field name="name" label="Trek name" :value="$t?->name" required maxlength="150" wide />
                <x-admin.field name="route_type" label="Type">
                    <select id="field-route_type" name="route_type">
                        @foreach (['trek' => 'Multi-day trek', 'hike' => 'Day hike'] as $value => $text)
                            <option value="{{ $value }}" @selected(old('route_type', $t?->route_type ?? 'trek') === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <x-admin.field name="difficulty" label="Difficulty">
                    <select id="field-difficulty" name="difficulty">
                        @foreach (\App\Http\Requests\Admin\TrekkingPackageRequest::DIFFICULTIES as $value)
                            <option value="{{ $value }}" @selected(old('difficulty', $t?->difficulty ?? 'unknown') === $value)>{{ ucfirst($value) }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <x-admin.field name="is_active" label="Status">
                    <select id="field-is_active" name="is_active">
                        <option value="0" @selected((string) old('is_active', $t ? (int) $t->is_active : 0) === '0')>Draft (hidden)</option>
                        <option value="1" @selected((string) old('is_active', $t ? (int) $t->is_active : 0) === '1')>Published</option>
                    </select>
                </x-admin.field>
                <x-admin.field name="region" label="Region" :value="$t?->region" maxlength="120" />
                <x-admin.field name="start_name" label="Starting point" :value="$t?->start_name" maxlength="150" />
                <x-admin.field name="end_name" label="Ending point" :value="$t?->end_name" maxlength="150" />
                <x-admin.field name="typical_days" label="Duration (days)" type="number" min="1" max="60" :value="$t?->typical_days" />
                <x-admin.field name="total_distance_km" label="Distance (km)" type="number" min="0" step="0.1" :value="$t?->total_distance_km" />
                <x-admin.field name="max_altitude_m" label="Max altitude (m)" type="number" min="0" max="9000" :value="$t?->max_altitude_m" />
            </div>
        </fieldset>
        <fieldset class="admin-fieldset">
            <legend>Notes &amp; source</legend>
            <x-admin.field name="description" label="Description" wide>
                <textarea id="field-description" name="description" rows="3" maxlength="10000">{{ old('description', $t?->description) }}</textarea>
            </x-admin.field>
            <div class="admin-form-grid">
                <x-admin.field name="permit_notes" label="Permits">
                    <textarea id="field-permit_notes" name="permit_notes" rows="2" maxlength="2000">{{ old('permit_notes', $t?->permit_notes) }}</textarea>
                </x-admin.field>
                <x-admin.field name="season_notes" label="Season">
                    <textarea id="field-season_notes" name="season_notes" rows="2" maxlength="2000">{{ old('season_notes', $t?->season_notes) }}</textarea>
                </x-admin.field>
                <x-admin.field name="source_name" label="Source name" :value="$t?->source_name" maxlength="150" />
                <x-admin.field name="source_url" label="Source URL" type="url" :value="$t?->source_url" maxlength="500" />
            </div>
        </fieldset>
        <fieldset class="admin-fieldset">
            <legend>Package price, lodging &amp; meals</legend>
            <p class="admin-field-hint">Published package details are reference data, shown to travellers apart from estimated costs and their own expenses. Leave a field blank when the source does not state it.</p>
            <div class="admin-form-grid admin-form-grid-3">
                <x-admin.field name="published_price" label="Published price (per person)" type="number" min="0" step="0.01" :value="$t?->published_price" />
                <x-admin.field name="price_currency" label="Price currency" :value="$t?->price_currency" maxlength="3" hint="ISO code, e.g. USD" />
                <x-admin.field name="price_basis" label="Price basis" :value="$t?->price_basis" maxlength="255" />
                <x-admin.field name="accommodation_summary" label="Accommodation" :value="$t?->accommodation_summary" maxlength="255" />
                <x-admin.field name="meals_summary" label="Meals" :value="$t?->meals_summary" maxlength="255" />
                <x-admin.field name="transport_summary" label="Transport" :value="$t?->transport_summary" maxlength="255" />
                @if (($t?->source_type ?? 'manual') !== 'curated')
                    <x-admin.field name="linked_route_id" label="Supplements curated route" wide>
                        <select id="field-linked_route_id" name="linked_route_id">
                            <option value="">None</option>
                            @foreach ($curatedRoutes ?? [] as $id => $name)
                                <option value="{{ $id }}" @selected((string) old('linked_route_id', $t?->linked_route_id) === (string) $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </x-admin.field>
                @endif
            </div>
        </fieldset>
        <p class="admin-note"><x-admin.icon name="info" size="14" /><span>Stages and trail geometry are imported with <code>php artisan catalog:import-treks</code> (curated routes) or <code>php artisan catalog:import-trek-references</code> (published packages) and are not edited here. Fields you change on an imported package are kept on future imports.</span></p>
    </div>
    <x-admin.modal-footer :in-modal="$inModal" :back-url="$backUrl" :submit="$t ? 'Save changes' : 'Add package'" />
</form>
