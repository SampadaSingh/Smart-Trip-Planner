<?php

namespace App\Services\Geographic;

use App\Algorithms\Haversine;
use InvalidArgumentException;

class NepalBoundaryValidator
{
    public const ENVELOPE_SOUTH = 26.347;

    public const ENVELOPE_NORTH = 30.447;

    public const ENVELOPE_WEST = 80.058;

    public const ENVELOPE_EAST = 88.201;

    /**
     * Simplified clockwise boundary polygon of Nepal (lat, lng pairs).
     * Covers Darchula/Humla northwest, Mustang/Rasuwa/Solukhumbu/Taplejung northern arc,
     * Mechi/Jhapa eastern corner, and Terai southern border back to Kanchanpur.
     */
    private const POLYGON = [
        [30.18, 80.22],
        [30.447, 81.25],
        [30.18, 82.10],
        [29.75, 83.05],
        [29.32, 83.95],
        [28.95, 84.55],
        [28.45, 85.15],
        [28.35, 85.85],
        [28.05, 86.45],
        [27.99, 86.93], // Mount Everest / Khumbu border
        [27.88, 87.60],
        [27.85, 88.14], // Taplejung / Kanchenjunga
        [27.20, 88.12],
        [26.64, 88.19], // Mechi / Jhapa
        [26.35, 87.30], // Morang / Sunsari
        [26.45, 86.25], // Saptari / Siraha / Janakpur
        [26.75, 85.30],
        [26.95, 84.88], // Birgunj / Parsa
        [27.42, 83.90], // Nawalparasi / Triveni
        [27.42, 83.10], // Lumbini / Kapilvastu
        [27.72, 82.35], // Dang / Banke
        [28.04, 81.62], // Nepalgunj
        [28.45, 81.10], // Bardiya / Kailali
        [28.88, 80.06], // Kanchanpur / Mahakali
        [29.55, 80.18], // Baitadi / Dadeldhura
    ];

    public function validate(?float $latitude, ?float $longitude, float $borderToleranceKm = 12.0): array
    {
        if ($latitude === null || $longitude === null) {
            return [
                'valid_coordinates' => false,
                'in_envelope' => false,
                'in_polygon' => false,
                'in_nepal' => false,
                'within_tolerance' => false,
                'distance_to_nepal_km' => null,
                'status' => 'missing_coordinates',
                'reason' => 'Coordinates are missing.',
            ];
        }

        try {
            Haversine::validate($latitude, $longitude);
        } catch (InvalidArgumentException) {
            return [
                'valid_coordinates' => false,
                'in_envelope' => false,
                'in_polygon' => false,
                'in_nepal' => false,
                'within_tolerance' => false,
                'distance_to_nepal_km' => null,
                'status' => 'invalid_coordinates',
                'reason' => 'Coordinates fall outside valid WGS84 bounds (-90..90, -180..180).',
            ];
        }

        $inEnvelope = $latitude >= self::ENVELOPE_SOUTH
            && $latitude <= self::ENVELOPE_NORTH
            && $longitude >= self::ENVELOPE_WEST
            && $longitude <= self::ENVELOPE_EAST;

        $inPolygon = $this->pointInPolygon($latitude, $longitude);
        $distanceKm = $inPolygon ? 0.0 : $this->minDistanceToPolygonEdgesKm($latitude, $longitude);
        $withinTolerance = $inPolygon || ($inEnvelope && $distanceKm <= $borderToleranceKm);

        $status = match (true) {
            $inPolygon => 'valid',
            $withinTolerance => 'border_proximity',
            default => 'outside_nepal',
        };

        $reason = match ($status) {
            'valid' => 'Coordinates lie inside Nepal.',
            'border_proximity' => sprintf('Coordinates lie near the Nepal border (%.2f km from simplified polygon).', $distanceKm),
            default => sprintf('Coordinates (%.5f, %.5f) lie outside Nepal (%.1f km from Nepal boundary).', $latitude, $longitude, $distanceKm),
        };

        return [
            'valid_coordinates' => true,
            'in_envelope' => $inEnvelope,
            'in_polygon' => $inPolygon,
            'in_nepal' => $inPolygon || $withinTolerance,
            'within_tolerance' => $withinTolerance,
            'distance_to_nepal_km' => round($distanceKm, 2),
            'status' => $status,
            'reason' => $reason,
        ];
    }

    public function inspect(?float $latitude, ?float $longitude, float $borderToleranceKm = 12.0): array
    {
        return $this->validate($latitude, $longitude, $borderToleranceKm);
    }

    public function isWithinNepal(?float $latitude, ?float $longitude, float $borderToleranceKm = 12.0): bool
    {
        return $this->validate($latitude, $longitude, $borderToleranceKm)['in_nepal'];
    }

    private function pointInPolygon(float $lat, float $lng): bool
    {
        $inside = false;
        $count = count(self::POLYGON);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            $latI = self::POLYGON[$i][0];
            $lngI = self::POLYGON[$i][1];
            $latJ = self::POLYGON[$j][0];
            $lngJ = self::POLYGON[$j][1];

            $intersects = (($lngI > $lng) !== ($lngJ > $lng))
                && ($lat < ($latJ - $latI) * ($lng - $lngI) / (($lngJ - $lngI) ?: 1e-12) + $latI);
            if ($intersects) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private function minDistanceToPolygonEdgesKm(float $lat, float $lng): float
    {
        $minMeters = INF;
        $count = count(self::POLYGON);
        for ($i = 0; $i < $count; $i++) {
            $a = self::POLYGON[$i];
            $b = self::POLYGON[($i + 1) % $count];
            $closest = $this->closestPointOnSegment($lat, $lng, $a[0], $a[1], $b[0], $b[1]);
            $meters = Haversine::meters($lat, $lng, $closest[0], $closest[1]);
            if ($meters < $minMeters) {
                $minMeters = $meters;
            }
        }

        return $minMeters / 1000.0;
    }

    private function closestPointOnSegment(float $pLat, float $pLng, float $aLat, float $aLng, float $bLat, float $bLng): array
    {
        $dx = $bLat - $aLat;
        $dy = $bLng - $aLng;
        $lenSq = $dx * $dx + $dy * $dy;
        if ($lenSq <= 0.0) {
            return [$aLat, $aLng];
        }
        $t = max(0.0, min(1.0, (($pLat - $aLat) * $dx + ($pLng - $aLng) * $dy) / $lenSq));

        return [$aLat + $t * $dx, $aLng + $t * $dy];
    }
}
