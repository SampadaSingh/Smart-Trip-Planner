@extends('layouts.admin')
@section('title', 'Geographic data')
@section('content')
<header class="workspace-welcome">
    <div>
        <p class="eyebrow">Geographic administration</p>
        <h1>Places and source data</h1>
        <p>Import bounded OpenStreetMap data, audit Nepal quality, resolve duplicates, and protect verified edits.</p>
    </div>
    <a class="button button-outline" href="{{ route('geographic.explore') }}">Open discovery</a>
</header>

<div class="mt-5 flex flex-wrap gap-3">
    <a class="button button-primary" href="{{ route('admin.geographic.sources.index') }}">Review imported source places</a>
    <a class="button button-outline" href="{{ route('admin.geographic.quality.index') }}">Quality audit report</a>
    <a class="button button-outline" href="{{ route('admin.geographic.reviews.index') }}">Review &amp; stale queue ({{ $governanceStats['pending_reviews'] ?? 0 }} / {{ $governanceStats['stale_attractions'] ?? 0 }})</a>
    <a class="button button-outline" href="{{ route('admin.geographic.duplicates.index') }}">Duplicate candidates ({{ $governanceStats['pending_duplicates'] ?? 0 }})</a>
</div>

<nav class="flex flex-wrap gap-4 my-6" aria-label="Planning references">@foreach(['categories'=>'Attraction categories','interests'=>'Interest tags','transport-modes'=>'Transport modes','transport-rates'=>'Transport rates'] as $kind=>$label)<a class="text-link" href="{{ route('admin.geographic.references.index',$kind) }}">{{ $label }}</a>@endforeach</nav>

@if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice notice-error" role="alert"><p>Review the following before continuing:</p><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@if(session('import_preview'))<section class="notice notice-success"><h2>Dry-run summary</h2><pre class="geographic-json">{{ json_encode(session('import_preview'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></section>@endif

<div class="geographic-admin-grid">
    <section class="profile-form-section"><h2>Import or synchronize OSM places</h2>
        <form method="POST" action="{{ route('admin.geographic.imports.store') }}" class="auth-form">@csrf
            <div class="profile-form-grid">
                <div class="form-field"><label for="import-destination">Assign destination</label><x-destination-picker id="import-destination" name="destination_id" :value="old('destination_id')" required /></div>
                <div class="form-field"><label for="import-operation">Operation</label><select id="import-operation" name="operation"><option value="import">Import places</option><option value="sync" @selected(old('operation')==='sync')>Synchronize existing scope</option></select></div>
                <div class="form-field"><label for="scope-type">Geographic scope</label><select id="scope-type" name="scope_type">@foreach(['radius'=>'Center and radius','city'=>'City','bbox'=>'Bounding box','area'=>'OSM administrative area'] as $value=>$label)<option value="{{ $value }}" @selected(old('scope_type','radius')===$value)>{{ $label }}</option>@endforeach</select></div>
                <div class="form-field"><label for="import-city">City (city scope)</label><input id="import-city" name="city" maxlength="120" value="{{ old('city') }}"></div>
                <div class="form-field"><label for="import-lat">Latitude (radius scope)</label><input id="import-lat" name="lat" type="number" step="any" min="-90" max="90" value="{{ old('lat') }}"></div>
                <div class="form-field"><label for="import-lng">Longitude (radius scope)</label><input id="import-lng" name="lng" type="number" step="any" min="-180" max="180" value="{{ old('lng') }}"></div>
                <div class="form-field"><label for="import-radius">Radius in meters</label><input id="import-radius" name="radius" type="number" min="100" max="25000" value="{{ old('radius',5000) }}"></div>
                <div class="form-field"><label for="import-bbox">Bounding box: south,west,north,east</label><input id="import-bbox" name="bbox" value="{{ old('bbox') }}" maxlength="120" placeholder="27.68,85.28,27.74,85.36"></div>
                <div class="form-field"><label for="import-area">OSM area ID (area scope)</label><input id="import-area" name="area_id" type="number" min="1" max="5000000000" value="{{ old('area_id') }}"></div>
            </div>
            <p class="field-hint">Fill the fields for the selected scope. Administrative areas are intersected with a 5 km radius around the selected destination; it must have coordinates. Large regions require local extracts (`catalog:import-nepal` / `osm:import-pbf`) or a private provider.</p>
            <fieldset><legend class="mb-3 font-semibold text-brand-deep">Categories</legend><div class="geographic-category-grid">@foreach($categories as $slug=>$category)<label class="checkbox-field"><input type="checkbox" name="categories[]" value="{{ $slug }}" @checked(in_array($slug,old('categories',['attractions','historic','museums']),true))><span>{{ $category['name'] }}</span></label>@endforeach</div></fieldset>
            <label class="checkbox-field"><input type="checkbox" name="dry_run" value="1" @checked(old('dry_run'))>Preview only (dry run)</label>
            <button class="button button-primary" type="submit">Submit geographic import</button>
            <p class="field-hint">Imports run in the queue. Public data is incomplete; synchronization preserves protected edits and marks missing snapshot records stale instead of deleting them.</p>
        </form>
    </section>
    <section class="profile-form-section"><h2>Create a destination</h2><p class="field-hint">Enter real geographic information. Leave unknown coordinates blank.</p>
        <form method="POST" action="{{ route('admin.geographic.destinations.store') }}" class="auth-form">@csrf @include('admin.geographic.destination-fields',['destination'=>null,'prefix'=>'new','destinations'=>$destinations])<button class="button button-outline" type="submit">Create destination</button></form>
    </section>
</div>

<section class="dashboard-section"><h2>Import history and progress</h2><p class="field-hint">Progress refreshes while imports are queued or running. Failures retain their history and downloadable error reports.</p>
    <div class="geographic-table-wrap"><table class="geographic-table"><thead><tr><th>Run</th><th>Provider / Op</th><th>Status</th><th>Committed counts</th><th>Duration / Activity</th><th>Actions</th></tr></thead><tbody>
        @forelse($runs as $run)<tr data-import-run data-status-url="{{ route('admin.geographic.imports.status',$run) }}" data-state="{{ $run->status }}"><td>#{{ $run->id }}@if($run->is_dry_run) <small>(dry-run)</small>@endif</td><td>{{ $run->source_provider ?? 'osm' }} · {{ $run->operation }}</td><td><strong data-import-state>{{ $run->status }}</strong><p data-import-error class="field-error">{{ $run->error }}</p></td><td data-import-counts>{{ json_encode($run->counters ?? []) }}</td><td data-import-heartbeat>{{ $run->duration_ms !== null ? $run->duration_ms.' ms · ' : '' }}{{ $run->heartbeat_at?->format('Y-m-d H:i:s') ?? 'Not started' }}</td><td><div class="flex flex-col gap-1"><a class="text-link" href="{{ route('admin.geographic.imports.errors', $run) }}">Error CSV</a>@if(in_array($run->status,['failed','partial'],true))<form method="POST" action="{{ route('admin.geographic.imports.retry',$run) }}">@csrf<button class="text-link" type="submit">Retry scope</button></form>@endif</div></td></tr>@empty<tr><td colspan="6">No imports have been submitted.</td></tr>@endforelse
    </tbody></table></div>{{ $runs->links() }}
</section>

<section class="dashboard-section"><h2>Review catalog records</h2>
    <form method="GET" class="geographic-search">
        <div class="form-field"><label for="admin-place-query">Place name</label><input id="admin-place-query" name="q" value="{{ request('q') }}" maxlength="120"></div>
        <div class="form-field"><label for="review-filter">Review</label><select id="review-filter" name="review"><option value="">All records</option><option value="incomplete" @selected(request('review')==='incomplete')>Incomplete or unverified</option><option value="duplicates" @selected(request('review')==='duplicates')>Possible duplicate names</option><option value="stale" @selected(request('review')==='stale')>Stale records</option><option value="rejected" @selected(request('review')==='rejected')>Rejected</option></select></div>
        <div class="form-field"><label for="readiness-filter">Readiness state</label><select id="readiness-filter" name="readiness_status"><option value="">All states</option>@foreach(\App\Models\Attraction::READINESS_STATES as $state)<option value="{{ $state }}" @selected(request('readiness_status')===$state)>{{ ucfirst(str_replace('_',' ',$state)) }}</option>@endforeach</select></div>
        <div class="form-field"><label for="admin-destination-filter">Destination</label><x-destination-picker id="admin-destination-filter" name="destination_id" :value="request('destination_id')" empty-label="All destinations" include-inactive /></div>
        <button class="button button-outline" type="submit">Filter records</button>
    </form>
    <p class="field-hint my-4">Matching names flag candidates for manual review; they are never merged automatically. Bulk approval validates every selected record against safety, boundary, duplicate, and completeness rules before committing.</p>

    <form method="POST" action="{{ route('admin.geographic.attractions.bulk-approve') }}">
        @csrf
        <div class="mb-3 flex flex-wrap items-center gap-3">
            <label for="bulk-target-state" class="text-sm font-medium">Bulk safe approval target:</label>
            <select id="bulk-target-state" name="target_state">
                <option value="verified">Verified</option>
                <option value="published">Published</option>
            </select>
            <button class="button button-outline button-small" type="submit">Approve selected (safe criteria only)</button>
        </div>
        <div class="geographic-table-wrap"><table class="geographic-table"><thead><tr><th>Select</th><th>Place</th><th>Destination / category</th><th>Source identity</th><th>Quality &amp; Readiness</th><th>Action</th></tr></thead><tbody>
            @forelse($places as $place)
                <tr>
                    <td><input type="checkbox" name="attraction_ids[]" value="{{ $place->id }}" aria-label="Select {{ $place->name }}"></td>
                    <td>{{ $place->name }} @unless($place->is_active)<small>Inactive</small>@endunless @if($place->is_stale)<small class="text-amber-700">Stale</small>@endif</td>
                    <td>{{ $place->destination?->name }}<br>{{ $place->category?->name ?? 'Uncategorized' }}</td>
                    <td>{{ $place->source_provider }} {{ $place->osm_type }} {{ $place->osm_id }}<br><small>{{ $place->source_license ?? 'License unrecorded' }}</small></td>
                    <td><strong>{{ $readinessById[$place->id]['ready'] ? 'Planning-ready evidence' : 'Planning data incomplete' }}</strong><br>Score: {{ (int) ($place->quality_score ?? 0) }}/100 · State: {{ $place->readiness_status ?? 'draft' }}<br>{{ count($readinessById[$place->id]['missing']) }} missing checks<br>{{ $place->verification_status }} · {{ $place->last_synced_at?->format('Y-m-d') ?? 'Never synced' }}</td>
                    <td><a class="text-link" href="{{ route('admin.geographic.attractions.edit',$place) }}">Review / edit</a></td>
                </tr>
            @empty
                <tr><td colspan="6">No matching records.</td></tr>
            @endforelse
        </tbody></table></div>
    </form>
    {{ $places->links() }}
</section>

<section class="dashboard-section" id="manage-destinations"><h2>Manage destinations</h2><form method="GET" action="{{ route('admin.geographic.index') }}#manage-destinations" class="mb-4 flex flex-wrap items-end gap-3">@foreach(request()->except(['destination_q', 'destinations_page']) as $key => $val)@if(is_string($val))<input type="hidden" name="{{ $key }}" value="{{ $val }}">@endif @endforeach<div class="form-field min-w-0 flex-1"><label for="destination-q">Find a destination</label><input id="destination-q" name="destination_q" value="{{ request('destination_q') }}" maxlength="120" placeholder="Name of a city, town or village"></div><button class="button button-outline" type="submit">Search</button></form><p class="field-hint mb-3">{{ number_format($destinations->total()) }} destination(s).</p><div class="grid gap-4">@foreach($destinations as $destination)<details class="profile-form-section"><summary>{{ $destination->name }} ({{ ucfirst(str_replace('_',' ',$destination->destination_type)) }}) · Score {{ (int) ($destination->quality_score ?? 0) }}% · {{ $destination->is_active ? 'Active' : 'Inactive' }}</summary><form method="POST" action="{{ route('admin.geographic.destinations.update',$destination) }}" class="auth-form mt-5">@csrf @method('PUT')@include('admin.geographic.destination-fields',['destination'=>$destination,'prefix'=>'destination-'.$destination->id,'destinations'=>$destinations])<button class="button button-outline" type="submit">Save destination</button></form></details>@endforeach</div>{{ $destinations->fragment('manage-destinations')->links() }}</section>
@endsection
