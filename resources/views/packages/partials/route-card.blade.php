{{-- A mapped route with no package, shown with the same fields as a package card. --}}
@php
    $chips = [['label' => $route->isHike() ? 'Day hike' : 'Trek', 'tone' => 'kind']];
    if (in_array($route->difficulty, ['easy', 'moderate', 'hard'], true)) { $chips[] = ['label' => ucfirst($route->difficulty), 'tone' => $route->difficulty]; }
    if ($route->max_altitude_m) { $chips[] = ['label' => number_format($route->max_altitude_m).' m', 'tone' => 'alt']; }
    $reference = $routePrice($route);
@endphp
<li>
    <x-trip-card :kind="$route->isHike() ? 'hike' : 'trek'" :title="$route->name" :href="route('treks.show', $route)" heading-level="2"
        :place="$route->region" :days="$route->dayCount() ?: null" :chips="$chips" :excerpt="$route->description"
        price-lead="Price" :price="$reference ? $reference->price_currency.' '.number_format((float) $reference->published_price, 0) : null"
        :price-note="$reference ? 'per person · published package' : ($visitor ? 'not listed' : 'depends on your nationality')"
        :action="['label' => 'View route', 'method' => 'get', 'url' => route('treks.show', $route)]" />
</li>
