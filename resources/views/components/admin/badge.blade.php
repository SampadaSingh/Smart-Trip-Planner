@props(['tone' => 'neutral'])
{{-- tone: green (good), yellow (attention), red (problem), blue (info), neutral --}}
<span {{ $attributes->class(['admin-badge', 'admin-badge-'.$tone]) }}>{{ $slot }}</span>
