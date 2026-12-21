{{-- Planning reference editor (categories, interests, transport modes, transport rates).
     Field names and validation (CatalogReferenceRequest) are unchanged from the previous full-page form. --}}
<form method="POST" action="{{ route($record ? 'admin.geographic.references.update' : 'admin.geographic.references.store', ['kind' => $kind] + ($record ? ['reference' => $record->id] : [])) }}" class="admin-form" data-modal-form>
    @csrf
    @if ($record) @method('PUT') @endif
    <div class="admin-modal-body">
        <div class="admin-form-grid">
            @if ($kind === 'transport-rates')
                <x-admin.field name="transport_mode_id" label="Transport mode">
                    <select id="field-transport_mode_id" name="transport_mode_id" required>
                        <option value="">Choose a mode</option>
                        @foreach ($modes as $mode)<option value="{{ $mode->id }}" @selected((string) old('transport_mode_id', $record?->transport_mode_id) === (string) $mode->id)>{{ $mode->name }}{{ $mode->isSupported() ? '' : ' (route unavailable)' }}</option>@endforeach
                    </select>
                </x-admin.field>
                <x-admin.field name="destination_id" label="Destination scope" id="field-rate-destination">
                    <x-destination-picker id="field-rate-destination" name="destination_id" :value="old('destination_id', $record?->destination_id)" empty-label="All destinations (fallback)" include-inactive />
                </x-admin.field>
                <x-admin.field name="rate_method" label="Rate method">
                    <select id="field-rate_method" name="rate_method" required>
                        @foreach (['fixed' => 'Fixed fare', 'per_km' => 'Per kilometre', 'base_plus_per_km' => 'Base fare plus per kilometre', 'per_person' => 'Fixed fare per person'] as $key => $text)<option value="{{ $key }}" @selected(old('rate_method', $record?->rate_method) === $key)>{{ $text }}</option>@endforeach
                    </select>
                </x-admin.field>
                <x-admin.field name="currency" label="Currency">
                    <select id="field-currency" name="currency" required>
                        <option value="">Choose currency</option>
                        @foreach ($currencies as $code => $text)<option value="{{ $code }}" @selected(old('currency', $record?->currency) === $code)>{{ $code }} · {{ $text }}</option>@endforeach
                    </select>
                </x-admin.field>
                @foreach (['base_fare' => 'Base / fixed fare', 'rate_per_km' => 'Rate per kilometre', 'minimum_fare' => 'Minimum fare (blank if unknown)'] as $field => $text)
                    <x-admin.field :name="$field" :label="$text" type="number" min="0" max="99999999.99" step="0.01" :value="$record?->$field" />
                @endforeach
                <x-admin.field name="fare_basis" label="Fare basis">
                    <select id="field-fare_basis" name="fare_basis" required>
                        <option value="">Choose cost basis</option>
                        @foreach (['per_person' => 'Per person', 'per_vehicle' => 'Per vehicle / group'] as $key => $text)<option value="{{ $key }}" @selected(old('fare_basis', $record?->fare_basis) === $key)>{{ $text }}</option>@endforeach
                    </select>
                </x-admin.field>
                <x-admin.field name="cost_kind" label="Cost type">
                    <select id="field-cost_kind" name="cost_kind">
                        @foreach (['passenger_fare' => 'Passenger fare', 'operating' => 'Vehicle operating cost', 'free' => 'No fare', 'rental' => 'Rental'] as $key => $text)<option value="{{ $key }}" @selected(old('cost_kind', $record?->cost_kind ?? 'passenger_fare') === $key)>{{ $text }}</option>@endforeach
                    </select>
                </x-admin.field>
                <x-admin.field name="is_estimate" label="Price evidence">
                    <select id="field-is_estimate" name="is_estimate">
                        <option value="1" @selected((string) old('is_estimate', $record ? (int) $record->is_estimate : 1) === '1')>Planning estimate</option>
                        <option value="0" @selected((string) old('is_estimate', $record ? (int) $record->is_estimate : 1) === '0')>Published / reviewed figure</option>
                    </select>
                </x-admin.field>
                @foreach (['fuel_price_per_liter' => 'Fuel price per litre (optional)', 'fuel_liters_per_100km' => 'Fuel use, L/100 km (optional)', 'capacity_per_vehicle' => 'Travelers per vehicle (optional)'] as $field => $text)
                    <x-admin.field :name="$field" :label="$text" type="number" min="0" :step="$field === 'capacity_per_vehicle' ? 1 : '0.01'" :value="$record?->$field" />
                @endforeach
                @foreach (['effective_from' => 'Effective from', 'effective_to' => 'Effective through (optional)', 'verified_at' => 'Verification date'] as $field => $text)
                    <x-admin.field :name="$field" :label="$text" type="date" :value="$record?->$field?->format('Y-m-d')" :required="$field === 'effective_from'" />
                @endforeach
            @else
                @php($codeField = $kind === 'transport-modes' ? 'mode_code' : 'slug')
                <x-admin.field name="name" label="Name" :value="$record?->name" required maxlength="100" />
                <x-admin.field :name="$codeField" :label="($codeField === 'slug' ? 'Slug' : 'Mode code').' (lowercase words)'" :value="$record?->$codeField" required :maxlength="$codeField === 'slug' ? 120 : 50" />
                @if ($kind === 'transport-modes')
                    <x-admin.field name="routing_profile" label="Routing profile" hint="Only genuine provider datasets belong here; other modes use the speed estimates below." wide>
                        <select id="field-routing_profile" name="routing_profile">
                            <option value="">No supported route (estimate only)</option>
                            @foreach ($profiles as $profile)<option value="{{ $profile }}" @selected(old('routing_profile', $record?->routing_profile) === $profile)>{{ $profile }}</option>@endforeach
                        </select>
                    </x-admin.field>
                    @foreach (['speed_min_kph' => 'Minimum speed (km/h)', 'speed_max_kph' => 'Maximum speed (km/h)', 'estimated_speed_kph' => 'Average speed (km/h)', 'distance_factor' => 'Straight-line distance factor'] as $field => $text)
                        <x-admin.field :name="$field" :label="$text" type="number" :min="$field === 'distance_factor' ? '1' : '0.01'" :max="$field === 'distance_factor' ? '3' : '200'" step="0.01" :value="$record?->$field" />
                    @endforeach
                @endif
            @endif
            <x-admin.field name="is_active" label="Availability">
                <select id="field-is_active" name="is_active">
                    <option value="1" @selected((string) old('is_active', $record ? (int) $record->is_active : 1) === '1')>Active</option>
                    <option value="0" @selected((string) old('is_active', $record ? (int) $record->is_active : 1) === '0')>Inactive</option>
                </select>
            </x-admin.field>
        </div>
        @php($notesField = $kind === 'transport-rates' ? 'source_notes' : 'description')
        <x-admin.field :name="$notesField" :label="$kind === 'transport-rates' ? 'Rate source and assumptions (required for active rates)' : 'Description'" wide>
            <textarea id="field-{{ $notesField }}" name="{{ $notesField }}" rows="3" maxlength="{{ $kind === 'transport-modes' ? 255 : 5000 }}">{{ old($notesField, $record?->$notesField) }}</textarea>
        </x-admin.field>
        @if ($kind === 'transport-rates')
            <p class="admin-note"><x-admin.icon name="info" size="14" /><span>Distance uses routed kilometres. Per-person rates multiply by travelers; vehicle operating costs do not. Overlapping active periods for the same scope are rejected.</span></p>
        @else
            <p class="admin-note"><x-admin.icon name="info" size="14" /><span>Deactivate unavailable records instead of deleting references used by existing data.</span></p>
        @endif
    </div>
    <x-admin.modal-footer :in-modal="$inModal" :back-url="$backUrl" :submit="$record ? 'Save changes' : 'Add'" />
</form>
