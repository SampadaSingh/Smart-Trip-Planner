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
}
