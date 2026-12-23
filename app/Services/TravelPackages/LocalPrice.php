<?php

namespace App\Services\TravelPackages;

use App\Models\TravelPackage;

/**
 * The price a Nepali traveller is shown. An entered price wins; otherwise a rough estimate from the number
 * of days. The imported foreigner price is never converted or discounted into a local one.
 */
final class LocalPrice
{
    /** @return array{min: int, max: ?int, estimated: bool, note: string}|null */
    public static function for(TravelPackage $package): ?array
    {
        if ($entered = $package->localPrice) {
            return ['min' => $entered->min_npr, 'max' => $entered->max_npr, 'estimated' => false,
                'note' => 'Local rate from '.$entered->source_name.', checked '.$entered->checked_on->format('j M Y')];
        }
        $rate = config('local_pricing.per_day.'.$package->package_type);
        $words = implode('|', array_map(preg_quote(...), config('local_pricing.exclude')));
        if (! $rate || ! $package->duration_days || preg_match('/\b('.$words.')\b/i', $package->name.' '.$package->transport_summary)) {
            return null;
        }

        return ['min' => $rate[0] * $package->duration_days, 'max' => $rate[1] * $package->duration_days, 'estimated' => true,
            'note' => 'Rough estimate for '.$package->duration_days.' '.($package->duration_days === 1 ? 'day' : 'days').', not a quote. Confirm the rate and what it covers with the operator.'];
    }

    public static function text(array $price): string
    {
        return 'NPR '.number_format($price['min']).($price['max'] && $price['max'] > $price['min'] ? ' – '.number_format($price['max']) : '');
    }
}
