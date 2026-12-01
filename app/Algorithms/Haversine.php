<?php

namespace App\Algorithms;

use InvalidArgumentException;

class Haversine
{
    public const EARTH_RADIUS_METERS = 6371000;

    public static function validate(float $latitude, float $longitude): void
    {
        if (! is_finite($latitude) || ! is_finite($longitude) || abs($latitude) > 90 || abs($longitude) > 180) {
            throw new InvalidArgumentException('Coordinates must be finite latitude -90..90 and longitude -180..180.');
        }
    }

    public static function meters(float $latitude1, float $longitude1, float $latitude2, float $longitude2): float
    {
        self::validate($latitude1, $longitude1);
        self::validate($latitude2, $longitude2);
        $deltaLatitude = deg2rad($latitude2 - $latitude1);
        $deltaLongitude = deg2rad($longitude2 - $longitude1);
        $a = sin($deltaLatitude / 2) ** 2 + cos(deg2rad($latitude1)) * cos(deg2rad($latitude2)) * sin($deltaLongitude / 2) ** 2;

        return 2 * self::EARTH_RADIUS_METERS * atan2(sqrt(min(1, max(0, $a))), sqrt(max(0, 1 - $a)));
    }

    public static function kilometers(float $latitude1, float $longitude1, float $latitude2, float $longitude2): float
    {
        return self::meters($latitude1, $longitude1, $latitude2, $longitude2) / 1000;
    }
}
