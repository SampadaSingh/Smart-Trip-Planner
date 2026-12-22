{{-- Creator and licence are shown to everyone; the source site only in admin. --}}
@if($image->creator || $image->license || ($showSource ?? false))
Photo: {{ $image->creator ?? 'creator not stated' }} · @if($image->license_url)<a href="{{ $image->license_url }}" target="_blank" rel="noopener noreferrer license">{{ $image->license }}</a>@else{{ $image->license ?? 'licence not stated' }}@endif @if($showSource ?? false) · via <a href="{{ $image->source_page_url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $image->provider }}</a>@endif
@endif
