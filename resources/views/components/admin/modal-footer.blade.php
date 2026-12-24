@props(['inModal' => true, 'backUrl' => null, 'submit' => null, 'cancel' => 'Cancel'])
{{-- Modal actions. In a modal Cancel closes it; on the full-page fallback it links back to the list. --}}
<footer {{ $attributes->class('admin-modal-footer') }}>
    @if ($inModal)
        <button type="button" class="admin-btn admin-btn-secondary" data-modal-close>{{ $submit ? $cancel : 'Close' }}</button>
    @else
        <a class="admin-btn admin-btn-secondary" href="{{ $backUrl }}">{{ $submit ? $cancel : 'Back to list' }}</a>
    @endif
    {{ $slot }}
    @if ($submit)
        <button type="submit" class="admin-btn admin-btn-primary" data-submit-label="{{ $submit }}">{{ $submit }}</button>
    @endif
</footer>
