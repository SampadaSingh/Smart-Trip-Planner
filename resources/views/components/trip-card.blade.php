{{--
    One itinerary card, shared by trip ideas, the trek catalog and My trips.
    Layout: a media header (photo, or a drawn banner when there is none) with badges, the place and the
    day count; then the title, meta chips (kind · difficulty · altitude), a short excerpt, and a footer
    with the price or budget on the left and the action on the right. Values that are unknown are left
    out, never guessed.

    chips:  list of ['label' => string, 'tone' => 'kind'|'easy'|'moderate'|'hard'|'alt'|'plain']
    badges: list of ['label' => string, 'tone' => 'accent'|'plain'|'success'|'muted']
    action: ['label' => string, 'context' => string (read by screen readers after the label), 'method' => 'get'|'post', 'url' => string, 'fields' => array]
--}}
@props([
    'kind' => 'sightseeing',
    'title',
    'href' => null,
    'place' => null,
    'days' => null,
    'chips' => [],
    'badges' => [],
    'excerpt' => null,
    'priceLead' => null,
    'price' => null,
    'priceNote' => null,
    'image' => null,
    'imageAlt' => null,
    'imageCredit' => null,
    'action' => null,
    'headingLevel' => 3,
])
@php
    $action ??= $href ? ['label' => 'Details', 'method' => 'get', 'url' => $href] : null;
    $tag = 'h'.max(2, min(4, (int) $headingLevel));
    $art = in_array($kind, ['trek', 'hike'], true) ? $kind : 'sightseeing';
@endphp
<article {{ $attributes->class(['trip-card', 'trip-card--'.$art]) }}>
    <div @class(['trip-card__media', 'trip-card__media--art' => ! $image])>
        @if($image)
            <img src="{{ $image }}" alt="{{ $imageAlt ?? $title }}" loading="lazy" decoding="async">
        @else
            <svg class="trip-card__art" viewBox="0 0 400 225" preserveAspectRatio="xMidYMax slice" aria-hidden="true" focusable="false">
                @if($art === 'sightseeing')
                    <path d="M0 190h400v35H0z" opacity=".35"/>
                    <path d="M60 190v-38h16v-12h-8l20-22 20 22h-8v12h16v38zM250 190v-52h-10l34-34 34 34h-10v52zM270 104l4-20 4 20z" opacity=".55"/>
                    <path d="M150 190v-62h-12l42-46 42 46h-12v20h10l-40 30v12zM176 82l4-28 4 28z" opacity=".8"/>
                @else
                    <path d="M0 225V150l70-62 46 38 74-84 62 70 40-30 108 93v50z" opacity=".45"/>
                    <path d="M0 225v-38l92-58 62 44 88-66 74 52 84-40v106z" opacity=".75"/>
                    <path d="m190 42 20 22-12-4-8 10-8-10-12 4z" fill="#fff" opacity=".8"/>
                @endif
            </svg>
        @endif
        @if($badges !== [])
            <span class="trip-card__badges">@foreach($badges as $badge)<span class="trip-card__badge trip-card__badge--{{ $badge['tone'] ?? 'plain' }}">{{ $badge['label'] }}</span>@endforeach</span>
        @endif
        @if($place)<span class="trip-card__place">{{ $place }}</span>@endif
        @if($days)<span class="trip-card__days">{{ $days }} {{ (int) $days === 1 ? 'day' : 'days' }}</span>@endif
    </div>
    <div class="trip-card__body">
        <{{ $tag }} class="trip-card__title">@if($href)<a href="{{ $href }}">{{ $title }}</a>@else{{ $title }}@endif</{{ $tag }}>
        @if($chips !== [])
            <p class="trip-card__meta">@foreach($chips as $chip)<span class="trip-card__chip trip-card__chip--{{ $chip['tone'] ?? 'plain' }}">{{ $chip['label'] }}</span>@endforeach</p>
        @endif
        @if($excerpt)<p class="trip-card__excerpt">{{ $excerpt }}</p>@endif
        {{ $slot }}
        <div class="trip-card__foot">
            <p class="trip-card__price">
                @if($priceLead)<span class="trip-card__price-lead">{{ $priceLead }}</span>@endif
                @if($price)<b>{{ $price }}</b>@endif
                @if($priceNote)<span class="trip-card__price-note">{{ $priceNote }}</span>@endif
            </p>
            @if($action)
                @if(($action['method'] ?? 'get') === 'post')
                    <form method="POST" action="{{ $action['url'] }}">
                        @csrf
                        @foreach($action['fields'] ?? [] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                        <button class="trip-card__action" type="submit">{{ $action['label'] }} <span aria-hidden="true">→</span></button>
                    </form>
                @else
                    <a class="trip-card__action" href="{{ $action['url'] }}">{{ $action['label'] }}@isset($action['context'])<span class="sr-only">: {{ $action['context'] }}</span>@endisset <span aria-hidden="true">→</span></a>
                @endif
            @endif
        </div>
        @if($imageCredit)<p class="trip-card__credit">Photo: {{ $imageCredit }}</p>@endif
    </div>
</article>
