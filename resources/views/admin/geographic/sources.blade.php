@extends('layouts.admin')
@section('title', 'Review imported places')
@section('content')
<a class="text-link" href="{{ route('admin.geographic.index') }}">← Geographic data</a>
<header class="workspace-welcome mt-6"><div><h1>Review imported places</h1><p>Source records remain separate from attractions. Review suitability and explicitly assign a destination and category before promotion.</p></div></header>
@if(session('status'))<p class="notice notice-success" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p class="notice notice-error" role="alert">{{ $errors->first() }}</p>@endif
<form method="GET" class="geographic-search"><div class="form-field"><label for="source-query">Source name</label><input id="source-query" name="q" value="{{ request('q') }}" maxlength="150"></div><div class="form-field"><label for="source-category">Source category</label><select id="source-category" name="category"><option value="">All source categories</option>@foreach($categories as $category)<option value="{{ $category->slug }}" @selected(request('category')===$category->slug)>{{ $category->name }}</option>@endforeach</select></div><button class="button button-outline">Search sources</button></form>
<div class="geographic-table-wrap mt-5"><table class="geographic-table"><thead><tr><th>Imported place</th><th>Source category / city</th><th>OSM identity</th><th>Action</th></tr></thead><tbody>@forelse($places as $place)<tr><td>{{ $place->displayName() }}<br><small>Imported source · Unreviewed</small></td><td>{{ $place->category?->name }}<br>{{ $place->city ?? 'No source city' }}</td><td>{{ $place->osm_type }}/{{ $place->osm_id }}</td><td><a class="text-link" href="{{ route('admin.geographic.sources.show', $place) }}">Review source</a></td></tr>@empty<tr><td colspan="4">No matching source places.</td></tr>@endforelse</tbody></table></div>{{ $places->links() }}
@include('admin.geographic.source-category-form')
@endsection
