<?php

namespace App\Contracts\Geographic;

interface RoutingProviderInterface
{
    /**
     * @param  list<array{latitude: float|int|string, longitude: float|int|string, id?: string|int}>  $coordinates
     * @return array<string, mixed>
     */
    public function route(array $coordinates, string $profile = 'driving'): array;
}
