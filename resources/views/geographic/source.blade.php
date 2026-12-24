@extends('layouts.marketing')
@section('title', $place->displayName().' | Smart Trip Planner')
@section('content')
<article class="site-container geographic-page">
    <a class="text-link" href="{{ route('geographic.explore') }}">← Explore places</a>
    <header class="workspace-welcome mt-6"><div><p class="eyebrow">{{ $place->category?->name ?? 'Place' }}</p><h1>{{ $place->displayName() }}</h1><p>{{ $place->city ?? $place->country_code }}</p></div></header>
    <p class="notice">Details for this place are limited. Check its location, hours and access before you go.</p>
    <div class="discovery-layout"><div><dl class="place-facts">
        @foreach(['name'=>'Original name','address'=>'Address','description'=>'Description','opening_hours'=>'Opening hours','phone'=>'Phone'] as $field=>$label)@if(filled($place->$field))<div><dt>{{ $label }}</dt><dd>{{ $place->$field }}</dd></div>@endif @endforeach
        <div><dt>Coordinates</dt><dd>{{ $place->latitude }}, {{ $place->longitude }}</dd></div>
    </dl>
    @if($place->website && in_array(strtolower(parse_url($place->website, PHP_URL_SCHEME) ?? ''), ['http','https'], true))<p><a class="text-link" href="{{ $place->website }}" rel="noopener noreferrer" target="_blank">Visit website ↗</a></p>@endif
    @if($attraction && $attraction->is_active && $attraction->destination?->is_active)<p class="mt-4"><a class="button button-outline" href="{{ route('geographic.places.show', $attraction) }}">Open the full place page to save it</a></p>@else<p class="field-hint mt-4">This place cannot be saved to a trip yet.</p>@endif
    @if(auth()->user()?->is_active && auth()->user()?->hasRole('admin'))<p class="mt-4"><a class="text-link" href="{{ route('admin.geographic.sources.show', $place) }}">Review for promotion</a></p>@endif
    <details class="mt-5"><summary>Names in other languages</summary><dl>@foreach($place->names ?? [] as $locale=>$name)<dt>{{ $locale }}</dt><dd>{{ $name }}</dd>@endforeach</dl></details>
    </div><x-maps.interactive-map :config="['tiles'=>config('geographic.tiles'), 'places'=>[array_merge($summary, ['name'=>$summary['label'], 'category'=>$summary['category']['name'] ?? 'Place'])]]" /></div>
    <p class="source-note">© OpenStreetMap contributors · ODbL. The map pin may not mark the exact entrance.</p>
</article>
@endsection
