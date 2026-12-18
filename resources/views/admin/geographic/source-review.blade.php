@extends('layouts.admin')
@section('title', 'Review source place')
@section('content')
<a class="text-link" href="{{ route('admin.geographic.sources.index') }}">← Imported places</a>
<header class="workspace-welcome mt-6"><div><p class="eyebrow">Imported source · {{ $place->osm_type }}/{{ $place->osm_id }}</p><h1>{{ $place->displayName() }}</h1><p>Source category: {{ $place->category?->name }} · City: {{ $place->city ?? 'Unknown' }}. A source city is not proof of destination containment.</p></div></header>
@if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice notice-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<p><a class="text-link" href="{{ route('geographic.sources.show', $place) }}">Inspect source details and map ↗</a></p>
<dl class="place-facts mt-5"><div><dt>Original name</dt><dd>{{ $place->name }}</dd></div><div><dt>Coordinates / origin</dt><dd>{{ $place->latitude }}, {{ $place->longitude }} · {{ $place->coordinate_source }}</dd></div><div><dt>Imported / last synchronized</dt><dd>{{ $place->imported_at }} / {{ $place->last_synced_at }}</dd></div></dl>
@if($attraction)
<p class="notice mt-5">This OSM identity already has an attraction. Repeated promotion preserves every existing value.</p><a class="button button-primary" href="{{ route('admin.geographic.attractions.edit', $attraction) }}">Review existing attraction #{{ $attraction->id }}</a>
@else
<form method="POST" action="{{ route('admin.geographic.sources.promote', $place) }}" class="profile-form mt-5">@csrf<section class="profile-form-section"><div class="profile-form-grid">
<div class="form-field"><label for="promotion-name">Attraction name</label><input id="promotion-name" name="name" value="{{ old('name', $place->displayName()) }}" required maxlength="180"></div>
<div class="form-field"><label for="promotion-destination">Destination (explicit assignment)</label><select id="promotion-destination" name="destination_id" required><option value="">Choose a destination</option>@foreach($destinations as $destination)<option value="{{ $destination->id }}" @selected((string)old('destination_id')===(string)$destination->id)>{{ $destination->name }}</option>@endforeach</select></div>
<div class="form-field"><label for="promotion-category">Attraction category (explicit assignment)</label><select id="promotion-category" name="category_id" required><option value="">Choose an attraction category</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string)old('category_id')===(string)$category->id)>{{ $category->name }}</option>@endforeach</select></div></div>
<label class="checkbox-field mt-5"><input type="checkbox" name="reviewed" value="1" required @checked(old('reviewed'))>I reviewed this source and its destination/category assignment and consider it suitable for the attraction catalog.</label><p class="field-hint">Promotion preserves source identity, names and provenance. Coordinates, costs, durations and schedules still need verification; the new attraction starts with “needs review” status.</p><button class="button button-primary" type="submit">Promote to attraction catalog</button></section></form>
@include('admin.geographic.source-category-form')
@endif
<details class="mt-6"><summary>Original source evidence</summary><pre class="geographic-json">{{ json_encode(['names'=>$place->names,'tags'=>$place->osm_tags,'version'=>$place->osm_version,'timestamp'=>$place->osm_updated_at], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre></details>
@endsection
