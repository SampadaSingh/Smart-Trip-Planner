<?php

namespace App\Contracts\Geographic;

interface GeocodingProviderInterface
{
    /**
     * @return list<array<string, mixed>>
     */
    public function search(string $query, string $country = 'np'): array;

    /**
     * @return array<string, mixed>
     */
    public function reverse(float $latitude, float $longitude): array;
}
