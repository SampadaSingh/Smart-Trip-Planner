{{-- Tab buttons for panels on the same page. Each panel is role="tabpanel" with id = key and aria-labelledby = key-tab;
     every panel but the first starts with hidden="until-found", so find-in-page still reaches it. --}}
@props(['tabs', 'label'])
<div class="detail-tabs" role="tablist" aria-label="{{ $label }}" data-tabs>
    @foreach($tabs as $id => $text)<button type="button" role="tab" id="{{ $id }}-tab" data-tab="{{ $id }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? 0 : -1 }}">{{ $text }}</button>@endforeach
</div>
<noscript><style>[role=tabpanel][hidden] { display: block; content-visibility: visible; }</style></noscript>
