{{-- Shown only when there is no nationality to pick a rate by. --}}
@if(! $visitor)
    <p class="field-hint">
        @guest
            <a class="text-link" href="{{ route('login') }}">Log in</a> to see the price for your nationality.
        @else
            @if(auth()->user()->hasRole('traveler'))
                <a class="text-link" href="{{ route('traveler.profile') }}">Set your nationality</a> to see prices.
            @else
                Travellers see prices according to their nationality.
            @endif
        @endguest
    </p>
@endif
