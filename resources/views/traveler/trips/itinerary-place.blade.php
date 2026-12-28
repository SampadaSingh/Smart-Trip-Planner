@if($place)
    @php
        $place->loadMissing('media');
        $media = $place->media->firstWhere('is_primary', true) ?? $place->media->first();
        $photoUrl = $media
            ? $media->displayUrl()
            : ($place->image_path ? asset($place->image_path) : null);
    @endphp
    @if($photoUrl)
        <figure class="my-1">
            <img class="itinerary-photo" src="{{ $photoUrl }}" alt="{{ $place->name }}" loading="lazy">
            @if($media)
                <figcaption class="field-hint text-xs">{{ $media->formattedAttribution() }}</figcaption>
            @endif
        </figure>
    @endif
    @if($place->description)<p class="itinerary-card-description">{{ Illuminate\Support\Str::limit($place->description, 180) }}</p>@endif
@endif
