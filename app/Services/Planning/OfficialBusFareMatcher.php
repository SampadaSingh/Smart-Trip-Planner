<?php

namespace App\Services\Planning;

final class OfficialBusFareMatcher
{
    public function match(array $fares, string $origin, string $destination, string $date, string $category = 'normal', ?string $route = null): ?array
    {
        $field = match ($category) {
            'normal' => 'normal_fare', 'deluxe' => 'deluxe_fare', 'super_deluxe' => 'super_deluxe_fare',
            default => null,
        };
        if ($field === null) {
            return null;
        }
        $from = DotmFareImporter::key($origin);
        $to = DotmFareImporter::key($destination);
        $routeKey = $route === null ? null : DotmFareImporter::key($route);
        $matches = array_values(array_filter($fares, fn ($fare) => ($fare['validity_status'] ?? null) === 'confirmed'
            && ($fare['is_active'] ?? false)
            && ($fare['origin_key'] ?? null) === $from && ($fare['destination_key'] ?? null) === $to
            && ($routeKey === null || DotmFareImporter::key($fare['route_details']) === $routeKey)
            && ($fare['currency'] ?? null) === 'NPR' && ($fare[$field] ?? null) !== null
            && ($fare['effective_from'] ?? null) !== null && $fare['effective_from'] <= $date
            && (($fare['effective_to'] ?? null) === null || $fare['effective_to'] >= $date)));

        return count($matches) === 1 ? $matches[0] + ['selected_category' => $category, 'selected_amount' => $matches[0][$field]] : null;
    }

    /**
     * A fare from the DoTM list whose effective date nobody has checked yet. It is good enough for an estimate.
     * Buses charge the same both ways, and where several roads are listed the shortest one is used.
     */
    public function published(array $fares, string $origin, string $destination, string $category = 'normal'): ?array
    {
        $field = match ($category) {
            'normal' => 'normal_fare', 'deluxe' => 'deluxe_fare', 'super_deluxe' => 'super_deluxe_fare',
            default => null,
        };
        if ($field === null) {
            return null;
        }
        $ends = [DotmFareImporter::key($origin), DotmFareImporter::key($destination)];
        $matches = array_values(array_filter($fares, fn ($fare) => ($fare['validity_status'] ?? null) === 'pending'
            && ($fare['is_active'] ?? false) && ($fare['currency'] ?? null) === 'NPR' && ($fare[$field] ?? null) !== null
            && ([$fare['origin_key'] ?? null, $fare['destination_key'] ?? null] === $ends
                || [$fare['destination_key'] ?? null, $fare['origin_key'] ?? null] === $ends)));
        usort($matches, fn ($a, $b) => (float) $a['distance_km'] <=> (float) $b['distance_km']);

        return $matches === [] ? null : $matches[0] + ['selected_category' => $category, 'selected_amount' => $matches[0][$field]];
    }
}
