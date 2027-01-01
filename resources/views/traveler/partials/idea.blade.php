@php
    $kind = $idea['kind'] === 'trek' ? (($idea['route_type'] ?? 'trek') === 'hike' ? 'day hike' : 'trek') : 'sightseeing';
    $facts = array_filter([
        $idea['duration_days'] ? $idea['duration_days'].' '.((int) $idea['duration_days'] === 1 ? 'day' : 'days') : null,
        ucfirst(trim(($idea['difficulty'] ?? '').' '.$kind)),
        ! empty($idea['max_altitude_m']) ? number_format($idea['max_altitude_m']).' m' : null,
    ]);
    $action = $idea['action'];
    $price = trim(($idea['price']['amount'] ?? '').' '.($idea['price']['note'] ?? ''));
@endphp
<li data-recommendation="{{ $idea['key'] }}">
    <span class="ideas__photo">
        @if($idea['image'])<img src="{{ $idea['image']['url'] }}" alt="" loading="lazy" decoding="async">@endif
        @if($idea['existing'] || $top)<span class="status-tag is-on">{{ $idea['existing'] ? 'In your trips' : 'Top match' }}</span>@endif
    </span>
    <h3>{{ $idea['title'] }}</h3>
    <p>{{ implode(' · ', $facts) }}</p>
    <p class="ideas__about">{{ $idea['description'] }}</p>
    @if($price || ! empty($idea['budget']))<p class="ideas__price">{{ $price ?: $idea['budget'] }}</p>@endif
    @if($idea['accommodation'])<p>Lodging: {{ $idea['accommodation'] }}</p>@endif
    <details>
        <summary>Why this</summary>
        <ul>@foreach($idea['reasons'] as $reason)<li>{{ $reason }}</li>@endforeach</ul>
    </details>
    @if(! empty($action['note']))<p>{{ $action['note'] }}</p>@endif
    @if($action['method'] === 'post')
        <form method="POST" action="{{ $action['url'] }}">
            @csrf
            @foreach($action['fields'] ?? [] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <button class="text-link" type="submit">{{ $action['label'] }}<span class="sr-only"> for {{ $idea['title'] }}</span></button>
        </form>
    @else
        <p class="ideas__go"><a class="text-link" href="{{ $action['url'] }}">{{ $action['label'] }}<span class="sr-only"> for {{ $idea['title'] }}</span></a></p>
    @endif
</li>
