<form method="GET" action="{{ url()->current() }}" class="package-currency">
    {{-- A typed budget belongs to the old currency, so it is not carried over. --}}
    @foreach(\Illuminate\Support\Arr::except(request()->query(), ['currency', 'budget', 'page']) as $name => $value)
        @foreach(\Illuminate\Support\Arr::wrap($value) as $item)<input type="hidden" name="{{ is_array($value) ? $name.'[]' : $name }}" value="{{ $item }}">@endforeach
    @endforeach
    <label>Currency<select name="currency" data-auto-submit>@foreach(config('package_recommendations.display_currencies') as $code)<option value="{{ $code }}" @selected($currency === $code)>{{ $code }}</option>@endforeach</select></label>
    <noscript><button class="button button-outline button-small" type="submit">Change</button></noscript>
</form>
