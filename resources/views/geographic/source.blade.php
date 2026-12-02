@extends('layouts.marketing')
@section('title', $place->displayName().' | Imported place')
@section('content')
<article class="site-container geographic-page">
    <a class="text-link" href="{{ route('geographic.explore') }}">← Explore imported places</a>
    <header class="workspace-welcome mt-6"><div><p class="eyebrow">Imported source · Unreviewed</p><h1>{{ $place->displayName() }}</h1><p>{{ $place->category?->name }} · {{ $place->city ?? $place->country_code }}</p></div></header>
    <p class="notice">This is an imported OpenStreetMap record, not a reviewed attraction. Its location, hours and suitability have not been verified.</p>
    <div class="discovery-layout"><div><dl class="place-facts">
        @foreach(['name'=>'Original name','address'=>'Address','description'=>'Source description','opening_hours'=>'Raw OSM hours','phone'=>'Phone','coordinate_source'=>'Coordinate origin','last_synced_at'=>'Last source sync'] as $field=>$label)<div><dt>{{ $label }}</dt><dd>{{ $place->$field ?? 'Unavailable' }}</dd></div>@endforeach
        <div><dt>OSM identity</dt><dd>{{ $place->osm_type }}/{{ $place->osm_id }}</dd></div>
        <div><dt>Coordinates</dt><dd>{{ $place->latitude }}, {{ $place->longitude }} (not a verified entrance)</dd></div>
    </dl><a class="text-link" href="{{ $summary['source_url'] }}" target="_blank" rel="noopener noreferrer">View OpenStreetMap source ↗</a>
    @if($place->website && in_array(strtolower(parse_url($place->website, PHP_URL_SCHEME) ?? ''), ['http','https'], true))<p><a class="text-link" href="{{ $place->website }}" rel="noopener noreferrer" target="_blank">Source website ↗</a></p>@endif
    @if($attraction && $attraction->is_active && $attraction->destination?->is_active)<p class="mt-4"><a class="button button-outline" href="{{ route('geographic.places.show', $attraction) }}">Open attraction catalog record to save</a></p>@else<p class="field-hint mt-4">Saving is available after administrator promotion into the attraction catalog.</p>@endif
    @if(auth()->user()?->is_active && auth()->user()?->hasRole('admin'))<p class="mt-4"><a class="text-link" href="{{ route('admin.geographic.sources.show', $place) }}">Review for promotion</a></p>@endif
    <details class="mt-5"><summary>Original multilingual names</summary><dl>@foreach($place->names ?? [] as $locale=>$name)<dt>{{ $locale }}</dt><dd>{{ $name }}</dd>@endforeach</dl></details>
    </div><x-maps.interactive-map :config="['tiles'=>config('geographic.tiles'), 'places'=>[array_merge($summary, ['name'=>$summary['label'], 'category'=>$summary['category']['name'] ?? 'Source place'])]]" /></div>
    <p class="source-note">© OpenStreetMap contributors · ODbL. Representative centers are not verified visitor entrances.</p>
</article>
@endsection
