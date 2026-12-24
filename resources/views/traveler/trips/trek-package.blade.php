{{-- Published reference package for a trek. Shown only from an administrator-verified import, in its own currency. --}}
@if($package)
    @php
        $price = $package['price'] !== null ? (float) $package['price'] : null;
        $travelers = max(1, (int) ($travelers ?? 1));
    @endphp
    <div class="trek-package-reference" data-trek-package>
        <h3>Published package (reference)</h3>
        <p>
            {{ $package['name'] }}
            @if($price !== null)
                · <strong>{{ $package['currency'] }} {{ number_format($price, 2) }}</strong> per person
                @if($travelers > 1) ({{ $package['currency'] }} {{ number_format($price * $travelers, 2) }} for {{ $travelers }} travellers) @endif
            @else
                · price not published
            @endif
        </p>
        @if($package['basis'])<p class="field-hint">{{ $package['basis'] }}. Prices are shown in the published currency and are not converted.</p>@endif
        <p class="field-hint">This published price is kept apart from the independent estimate and from your recorded expenses. If you book this package, do not record its included lodging, meals, permits or transport again as separate costs.</p>
        @if(!empty($package['accommodation']) || !empty($package['meals']))
            <p class="field-hint">@if(!empty($package['accommodation']))Lodging: {{ $package['accommodation'] }}. @endif @if(!empty($package['meals']))Meals: {{ $package['meals'] }}.@endif</p>
        @endif
        @if(!empty($package['inclusions']) || !empty($package['exclusions']))
            <details class="mt-2"><summary class="text-link">Included and not included in the package</summary>
                <div class="grid gap-3 sm:grid-cols-2 mt-2">
                    @if(!empty($package['inclusions']))<div><strong>Included</strong><ul class="list-disc pl-5">@foreach($package['inclusions'] as $item)<li>{{ $item }}</li>@endforeach</ul></div>@endif
                    @if(!empty($package['exclusions']))<div><strong>Not included</strong><ul class="list-disc pl-5">@foreach($package['exclusions'] as $item)<li>{{ $item }}</li>@endforeach</ul></div>@endif
                </div>
            </details>
        @endif
    </div>
@endif
