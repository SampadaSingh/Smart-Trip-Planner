@if($place)
    @if($place->image_path)<img class="itinerary-photo" src="{{ asset($place->image_path) }}" alt="{{ $place->name }}" loading="lazy">@endif
    @if($place->description)<p>{{ Illuminate\Support\Str::limit($place->description, 180) }}</p>@endif
@endif
