<?php

namespace App\Services\Geographic;

use App\Contracts\Geographic\DistanceMatrixProviderInterface;

class DistanceMatrixService implements DistanceMatrixProviderInterface
{
    // OSRM table distances are meters, durations seconds, null means unreachable.
    // https://project-osrm.org/docs/v5.24.0/api/#table-service
    public function __construct(private ProviderClient $client, private RoutingService $routing) {}

    public function matrix(array $coordinates, string $profile = 'driving'): array
    {
        $provider = $profile === 'walking' ? 'osrm_foot' : 'osrm';
        $requestProfile = $profile === 'walking' ? 'driving' : $profile;
        $coordinates = $this->routing->coordinates($coordinates, (int) config('geographic.max_matrix_points', 20));
        $this->routing->validateProfile($requestProfile);

        $result = $this->client->request($provider, '/table/v1/'.rawurlencode($requestProfile).'/'.$this->routing->coordinatePath($coordinates), [
            'annotations' => 'distance,duration',
        ], function (array $data) use ($coordinates, $profile, $provider): array {
            $this->routing->checkCode($data);
            if (! empty($data['fallback_speed_cells'])) {
                throw new GeographicException('The routing provider returned estimated straight-line matrix cells instead of road results.');
            }
            $count = count($coordinates);
            foreach (['distances', 'durations'] as $metric) {
                if (! isset($data[$metric]) || ! is_array($data[$metric]) || ! array_is_list($data[$metric]) || count($data[$metric]) !== $count) {
                    throw new GeographicException('The routing provider returned an incomplete distance matrix.');
                }
                foreach ($data[$metric] as $row) {
                    if (! is_array($row) || ! array_is_list($row) || count($row) !== $count) {
                        throw new GeographicException('The routing provider returned an incomplete distance matrix.');
                    }
                    foreach ($row as $value) {
                        if ($value !== null && ! $this->routing->metric($value)) {
                            throw new GeographicException('The routing provider returned invalid matrix distances or durations.');
                        }
                    }
                }
            }
            for ($row = 0; $row < $count; $row++) {
                for ($column = 0; $column < $count; $column++) {
                    if (($data['distances'][$row][$column] === null) !== ($data['durations'][$row][$column] === null)) {
                        throw new GeographicException('The routing provider returned inconsistent unreachable matrix cells.');
                    }
                }
            }

            return [
                'distances' => $data['distances'], 'durations' => $data['durations'],
                'distance_unit' => 'meters', 'duration_unit' => 'seconds',
                'profile' => $profile, 'provider' => $provider, 'distance_type' => $profile === 'walking' ? 'path' : 'road',
                'retrieved_at' => now()->toIso8601String(),
            ];
        });
        $result['coordinates'] = $coordinates;

        return $result;
    }
}
