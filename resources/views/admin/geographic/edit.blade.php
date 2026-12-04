@extends('layouts.admin')
@section('title','Review place')
@section('content')
<a class="text-link" href="{{ route('admin.geographic.index') }}">← Geographic data</a>
<header class="workspace-welcome mt-6">
    <div>
        <p class="eyebrow">Source review &amp; canonical governance</p>
        <h1>{{ $place->name }}</h1>
        <p>Saved edits become protected fields with provenance. Synchronization records external snapshots separately without overwriting reviewed values.</p>
    </div>
</header>
@if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice notice-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

<section class="profile-form-section my-6">
    <h2>Quality score &amp; Nepal boundary check</h2>
    <p class="mt-2"><strong>Completeness &amp; quality score:</strong> {{ $scoreReport['score'] }}/100 · <strong>Readiness:</strong> {{ ucfirst(str_replace('_', ' ', $place->readiness_status ?? 'draft')) }} · <strong>Bulk-approval eligible:</strong> {{ $scoreReport['passes_safe_bulk_approval'] ? 'Yes' : 'No ('.implode(', ', $scoreReport['bulk_approval_blockers']).')' }}</p>
    @if(!empty($scoreReport['missing_fields']))
        <p class="field-hint mt-1">Missing quality criteria: {{ implode(', ', $scoreReport['missing_fields']) }}</p>
    @endif
    @if($boundaryStatus)
        <p class="field-hint mt-1">Nepal boundary check: {{ $boundaryStatus['in_nepal'] ? 'Strictly inside Nepal border polygon' : ($boundaryStatus['within_tolerance'] ? 'Within border tolerance' : 'OUTSIDE NEPAL by '.$boundaryStatus['distance_to_nepal_km'].' km') }}</p>
    @endif
    <div class="mt-4 flex flex-wrap gap-3">
        <form method="POST" action="{{ route('admin.geographic.attractions.status', $place) }}">
            @csrf<input type="hidden" name="readiness_status" value="verified">
            <button class="button button-outline button-small" type="submit">Mark verified</button>
        </form>
        <form method="POST" action="{{ route('admin.geographic.attractions.status', $place) }}">
            @csrf<input type="hidden" name="readiness_status" value="published">
            <button class="button button-primary button-small" type="submit">Verify &amp; publish</button>
        </form>
        <form method="POST" action="{{ route('admin.geographic.attractions.status', $place) }}" class="flex items-center gap-2">
            @csrf<input type="hidden" name="readiness_status" value="rejected">
            <input name="reason" maxlength="500" placeholder="Rejection reason" required>
            <button class="button button-outline button-small" type="submit">Reject</button>
        </form>
        <form method="POST" action="{{ route('admin.geographic.attractions.status', $place) }}">
            @csrf<input type="hidden" name="readiness_status" value="stale">
            <button class="text-link" type="submit">Flag stale</button>
        </form>
    </div>
</section>

@include('geographic.readiness')

<form method="POST" action="{{ route('admin.geographic.attractions.update',$place) }}" class="profile-form">
    @csrf @method('PUT')
    <section class="profile-form-section">
        <div class="profile-form-grid">
            @foreach(['name'=>'Name','canonical_name'=>'Canonical name','local_name'=>'Local / Nepali name','latitude'=>'Latitude','longitude'=>'Longitude','address'=>'Address','website'=>'Website','phone'=>'Phone','email'=>'Contact email','estimated_visit_minutes'=>'Estimated visit (minutes)','entrance_fee'=>'Entrance fee ('.$place->fee_currency.')','wikidata_id'=>'Wikidata ID','geonames_id'=>'GeoNames ID','official_source_id'=>'Official source ID','ntb_reference'=>'NTB reference','source_license'=>'Source license'] as $field=>$label)
                <div class="form-field">
                    <label for="place-{{ $field }}">{{ $label }}</label>
                    <input id="place-{{ $field }}" name="{{ $field }}" value="{{ old($field,$place->$field) }}" @if($field==='name') required maxlength="180" @endif @if(in_array($field,['latitude','longitude','entrance_fee'])) type="number" step="any" @elseif(in_array($field,['estimated_visit_minutes','geonames_id'])) type="number" min="1" @elseif($field==='email') type="email" @else type="text" @endif>
                    @error($field)<p class="field-error">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <div class="form-field"><label for="place-destination">Destination</label><select id="place-destination" name="destination_id" required>@foreach($destinations as $destination)<option value="{{ $destination->id }}" @selected((string)old('destination_id',$place->destination_id)===(string)$destination->id)>{{ $destination->name }}</option>@endforeach</select></div>
            <div class="form-field"><label for="place-category">Category</label><select id="place-category" name="category_id"><option value="">Uncategorized</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string)old('category_id',$place->category_id)===(string)$category->id)>{{ $category->name }}</option>@endforeach</select></div>
            <div class="form-field"><label for="place-indoor-outdoor">Setting</label><select id="place-indoor-outdoor" name="indoor_outdoor">@foreach(['unknown'=>'Unknown','indoor'=>'Indoor','outdoor'=>'Outdoor','mixed'=>'Mixed'] as $val=>$lbl)<option value="{{ $val }}" @selected(old('indoor_outdoor',$place->indoor_outdoor ?? 'unknown')===$val)>{{ $lbl }}</option>@endforeach</select></div>
            @foreach(['child_suitability'=>'Child suitability','elderly_suitability'=>'Elderly suitability','mobility_suitability'=>'Mobility suitability'] as $sField=>$sLabel)
                <div class="form-field"><label for="place-{{ $sField }}">{{ $sLabel }}</label><select id="place-{{ $sField }}" name="{{ $sField }}">@foreach(\App\Models\Attraction::SUITABILITY_VALUES as $val)<option value="{{ $val }}" @selected(old($sField,$place->$sField ?? 'unknown')===$val)>{{ ucfirst(str_replace('_',' ',$val)) }}</option>@endforeach</select></div>
            @endforeach
            <div class="form-field"><label for="place-verification">Review status</label><select id="place-verification" name="verification_status">@foreach(['unverified','needs_review','verified'] as $status)<option value="{{ $status }}" @selected(old('verification_status',$place->verification_status)===$status)>{{ ucfirst(str_replace('_',' ',$status)) }}</option>@endforeach</select></div>
            <div class="form-field"><label for="place-readiness">Readiness state</label><select id="place-readiness" name="readiness_status">@foreach(\App\Models\Attraction::READINESS_STATES as $rState)<option value="{{ $rState }}" @selected(old('readiness_status',$place->readiness_status ?? 'draft')===$rState)>{{ ucfirst(str_replace('_',' ',$rState)) }}</option>@endforeach</select></div>
            <div class="form-field"><label for="place-active">Visibility</label><select id="place-active" name="is_active"><option value="1" @selected((string)old('is_active',(int)$place->is_active)==='1')>Active</option><option value="0" @selected((string)old('is_active',(int)$place->is_active)==='0')>Inactive</option></select></div>
            <div class="form-field"><label class="checkbox-field"><input type="checkbox" name="confirm_outside_nepal" value="1" @checked(old('confirm_outside_nepal'))><span>Confirm border/outside-Nepal placement if applicable</span></label></div>
        </div>
        @foreach(['short_description'=>'Short summary','description'=>'Description','visitor_notes'=>'Visitor notes','accessibility_notes'=>'Accessibility notes','contact_notes'=>'Contact notes'] as $field=>$label)
            <div class="form-field"><label for="place-{{ $field }}">{{ $label }}</label><textarea id="place-{{ $field }}" name="{{ $field }}" rows="{{ $field==='description' ? 4 : 2 }}" maxlength="{{ $field==='description' ? 10000 : 5000 }}">{{ old($field,$place->$field) }}</textarea></div>
        @endforeach
        @include('admin.geographic.planning-fields')
        <button class="button button-primary" type="submit">Save protected edits</button>
    </section>
</form>

@include('geographic.schedule-preview')

<section class="dashboard-section grid gap-6 md:grid-cols-2">
    <div class="profile-form-section">
        <h2>Alternate names, local names &amp; transliterations</h2>
        <ul class="list-disc pl-5 my-3">
            @forelse($place->aliases as $alias)
                <li class="mb-1">{{ $alias->alias }} <small>({{ $alias->alias_type }}{{ $alias->locale ? ', '.$alias->locale : '' }})</small>
                    <form method="POST" action="{{ route('admin.geographic.attractions.aliases.destroy', [$place, $alias]) }}" class="inline">
                        @csrf @method('DELETE')
                        <button class="text-link ml-2" type="submit">Remove</button>
                    </form>
                </li>
            @empty
                <li class="field-hint">No aliases recorded yet.</li>
            @endforelse
        </ul>
        <form method="POST" action="{{ route('admin.geographic.attractions.aliases.store', $place) }}" class="auth-form">
            @csrf
            <div class="profile-form-grid">
                <div class="form-field"><label for="alias-text">Alias / transliteration</label><input id="alias-text" name="alias" required maxlength="180" placeholder="e.g. Bouddhanath / बौद्धनाथ"></div>
                <div class="form-field"><label for="alias-type">Type</label><select id="alias-type" name="alias_type">@foreach(\App\Models\PlaceAlias::ALIAS_TYPES as $aType)<option value="{{ $aType }}">{{ ucfirst(str_replace('_', ' ', $aType)) }}</option>@endforeach</select></div>
                <div class="form-field"><label for="alias-lang">Locale (optional)</label><input id="alias-lang" name="locale" maxlength="16" placeholder="ne / en"></div>
            </div>
            <button class="button button-outline button-small" type="submit">Add alias</button>
        </form>
    </div>

    <div class="profile-form-section">
        <h2>Legal &amp; attributed photos</h2>
        <p class="field-hint">Store photographer/creator, license, source URL, and retrieval date. Only enable local thumbnail storage when permitted by the license.</p>
        <div class="my-3 grid gap-3">
            @forelse($place->media as $photo)
                <div class="rounded border border-slate-200 p-3">
                    <p><strong>{{ $photo->license }}</strong> · {{ $photo->creator_name }} ({{ $photo->provider }}) @if($photo->is_primary) <em>[Primary]</em>@endif</p>
                    <p class="text-xs break-all">{{ $photo->source_url }}</p>
                    <form method="POST" action="{{ route('admin.geographic.attractions.media.destroy', [$place, $photo]) }}" class="mt-1">
                        @csrf @method('DELETE')
                        <button class="text-link" type="submit">Remove media</button>
                    </form>
                </div>
            @empty
                <p class="field-hint">No attributed photos attached yet.</p>
            @endforelse
        </div>
        <form method="POST" action="{{ route('admin.geographic.attractions.media.store', $place) }}" class="auth-form">
            @csrf
            <div class="profile-form-grid">
                <div class="form-field"><label for="media-url">Source image URL</label><input id="media-url" name="source_url" type="url" required maxlength="1000"></div>
                <div class="form-field"><label for="media-license">License (e.g. CC-BY-SA-4.0)</label><input id="media-license" name="license" required maxlength="100"></div>
                <div class="form-field"><label for="media-creator">Photographer / creator</label><input id="media-creator" name="creator_name" required maxlength="255"></div>
                <div class="form-field"><label for="media-provider">Provider</label><input id="media-provider" name="provider" value="wikimedia_commons" required maxlength="50"></div>
                <div class="form-field"><label for="media-provider-id">Provider ID</label><input id="media-provider-id" name="provider_id" maxlength="150"></div>
                <div class="form-field"><label for="media-caption">Caption</label><input id="media-caption" name="caption" maxlength="500"></div>
            </div>
            <label class="checkbox-field"><input type="checkbox" name="is_primary" value="1" checked><span>Set as primary photo</span></label>
            <label class="checkbox-field"><input type="checkbox" name="local_storage_permitted" value="1"><span>License permits local thumbnail caching</span></label>
            <button class="button button-outline button-small mt-2" type="submit">Add attributed photo</button>
        </form>
    </div>
</section>

<section class="dashboard-section profile-form-section">
    <h2>Split record or restore merged child</h2>
    @if($mergedChildren->isNotEmpty())
        <p class="field-hint mb-2">Previously merged records into this place:</p>
        @foreach($mergedChildren as $child)
            <form method="POST" action="{{ route('admin.geographic.attractions.split', $place) }}" class="mb-2 flex items-center gap-3">
                @csrf<input type="hidden" name="child_attraction_id" value="{{ $child->id }}">
                <span>#{{ $child->id }} {{ $child->name }} ({{ $child->osm_type }} {{ $child->osm_id }})</span>
                <button class="button button-outline button-small" type="submit">Restore as separate place</button>
            </form>
        @endforeach
    @endif
    <form method="POST" action="{{ route('admin.geographic.attractions.split', $place) }}" class="auth-form mt-3">
        @csrf
        <div class="profile-form-grid">
            <div class="form-field"><label for="split-name">New separate place name</label><input id="split-name" name="name" maxlength="180" placeholder="e.g. Entrance Gate / Museum Wing"></div>
            <div class="form-field"><label for="split-lat">Latitude (optional)</label><input id="split-lat" name="latitude" type="number" step="any"></div>
            <div class="form-field"><label for="split-lng">Longitude (optional)</label><input id="split-lng" name="longitude" type="number" step="any"></div>
            <div class="form-field"><label for="split-reason">Reason</label><input id="split-reason" name="reason" maxlength="500"></div>
        </div>
        <button class="button button-outline button-small" type="submit">Split into separate attraction</button>
    </form>
</section>

<section class="dashboard-section"><h2>Field provenance &amp; source/license inspection</h2>
    <div class="geographic-table-wrap"><table class="geographic-table"><thead><tr><th>Field</th><th>Provider</th><th>Source / License</th><th>Confidence</th><th>Retrieved</th><th>Human reviewed</th></tr></thead><tbody>
        @forelse($place->provenances as $prov)
            <tr><td>{{ $prov->field_name }}</td><td>{{ $prov->provider }}</td><td>{{ $prov->source_url ?? $prov->source_identifier ?? '—' }}<br><small>{{ $prov->source_license ?? 'Unrecorded' }}</small></td><td>{{ $prov->confidence_score }}</td><td>{{ $prov->retrieved_at?->format('Y-m-d H:i') }}</td><td>{{ $prov->review_status === 'approved' ? 'Yes ('.$prov->reviewed_at?->format('Y-m-d').')' : ucfirst($prov->review_status ?? 'unreviewed') }}</td></tr>
        @empty
            <tr><td colspan="6">No field-level provenance records yet.</td></tr>
        @endforelse
    </tbody></table></div>
</section>

<section class="dashboard-section"><h2>Latest external evidence</h2><p class="field-hint">{{ $place->source_provider ?? 'Unspecified source' }} {{ $place->osm_type }} {{ $place->osm_id }} · {{ $place->coordinate_source ?? 'Unknown coordinate origin' }} · Last synchronized {{ $place->last_synced_at?->format('Y-m-d H:i:s') ?? 'never' }} UTC</p><p class="field-hint">Protected fields: {{ implode(', ',$place->curated_fields ?? []) ?: 'None recorded' }}</p><details class="mt-4"><summary>Compare displayed values with latest OSM snapshot</summary><div class="geographic-table-wrap"><table class="geographic-table"><thead><tr><th>Field</th><th>Displayed value</th><th>Latest external value</th></tr></thead><tbody>@foreach(($place->osm_snapshot ?? []) as $field=>$value)<tr><td>{{ $field }}</td><td>{{ is_scalar($place->getAttribute($field)) ? $place->getAttribute($field) : json_encode($place->getAttribute($field)) }}</td><td>{{ is_scalar($value) ? $value : json_encode($value,JSON_UNESCAPED_UNICODE) }}</td></tr>@endforeach</tbody></table></div></details><details class="mt-4"><summary>Original OSM tags</summary><pre class="geographic-json">{{ json_encode($place->osm_tags,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre></details></section>

<section class="dashboard-section"><h2>Admin review &amp; change log</h2>
    <div class="geographic-table-wrap"><table class="geographic-table"><thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Details / Diff</th></tr></thead><tbody>
        @forelse($activityLogs as $log)
            <tr><td>{{ $log->created_at?->format('Y-m-d H:i:s') }}</td><td>{{ $log->admin?->name ?? 'System' }}</td><td>{{ $log->action }}</td><td>{{ $log->description }}@if($log->old_values || $log->new_values)<br><small>Old: {{ json_encode($log->old_values) }} → New: {{ json_encode($log->new_values) }}</small>@endif</td></tr>
        @empty
            <tr><td colspan="4">No logged changes recorded for this record yet.</td></tr>
        @endforelse
    </tbody></table></div>
</section>
@endsection
