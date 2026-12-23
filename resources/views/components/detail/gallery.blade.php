{{-- Photo collage that becomes a swipe slider on small screens, with a full-screen viewer.
     Each photo: src, thumb, alt, caption, credit, creditUrl, licenseUrl. --}}
@props(['photos', 'label' => 'Photos'])
@php $photos = collect($photos)->values(); $total = $photos->count(); @endphp
@if($total === 0)
    <div class="gallery-empty"><x-planner-icon name="images" /><p>No photos yet</p></div>
@else
    <section class="gallery" aria-label="{{ $label }}" data-gallery>
        <div class="gallery-track" data-shown="{{ min($total, 4) }}" tabindex="0" role="group" aria-label="{{ $total }} {{ Str::plural('photo', $total) }}">
            @foreach($photos as $i => $photo)
                <a class="gallery-tile" href="{{ $photo['src'] }}" target="_blank" rel="noopener noreferrer nofollow" data-gallery-open="{{ $i }}">
                    <img src="{{ $i === 0 ? $photo['src'] : $photo['thumb'] }}" alt="{{ $photo['alt'] }}" width="1200" height="800" decoding="async" referrerpolicy="no-referrer"
                        @if($i === 0) fetchpriority="high" @elseif($i > 3) loading="lazy" @endif>
                </a>
            @endforeach
        </div>
        <button type="button" class="gallery-all" data-gallery-open="0"><x-planner-icon name="images" />{{ $total > 1 ? 'All '.$total.' photos' : 'View photo' }}</button>
        <dialog class="viewer" aria-label="{{ $label }}" closedby="any">
            <div class="viewer-bar">
                <p role="status" data-viewer-count>1 / {{ $total }}</p>
                <button type="button" class="viewer-button" data-viewer-close aria-label="Close photo viewer" title="Close" autofocus><x-planner-icon name="close" /></button>
            </div>
            <div class="viewer-stage">
                <div class="viewer-track" tabindex="0" role="group" aria-label="Photos, swipe or use the arrow keys">
                    @foreach($photos as $i => $photo)
                        <figure aria-label="{{ $i + 1 }} of {{ $total }}">
                            <img src="{{ $photo['src'] }}" alt="{{ $photo['alt'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                            <figcaption>
                                @if($photo['caption'])<span>{{ $photo['caption'] }}</span>@endif
                                @if($photo['credit'])<small>Photo: @if($photo['creditUrl'])<a href="{{ $photo['creditUrl'] }}" target="_blank" rel="noopener noreferrer">{{ $photo['credit'] }}</a>@else{{ $photo['credit'] }}@endif @if($photo['license'])· @if($photo['licenseUrl'])<a href="{{ $photo['licenseUrl'] }}" target="_blank" rel="noopener noreferrer license">{{ $photo['license'] }}</a>@else{{ $photo['license'] }}@endif @endif</small>@endif
                            </figcaption>
                        </figure>
                    @endforeach
                </div>
                @if($total > 1)
                    <button type="button" class="viewer-button viewer-previous" data-viewer-step="-1" aria-label="Previous photo" title="Previous"><x-planner-icon name="back" /></button>
                    <button type="button" class="viewer-button viewer-next" data-viewer-step="1" aria-label="Next photo" title="Next"><x-planner-icon name="chevron" /></button>
                @endif
            </div>
            @if($total > 1)
                <div class="viewer-thumbs">
                    @foreach($photos as $i => $photo)
                        <button type="button" data-viewer-go="{{ $i }}" aria-label="Show photo {{ $i + 1 }}" @if($i === 0) aria-current="true" @endif><img src="{{ $photo['thumb'] }}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer"></button>
                    @endforeach
                </div>
            @endif
        </dialog>
    </section>
@endif
