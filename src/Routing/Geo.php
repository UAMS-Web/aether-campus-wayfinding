<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

/**
 * Distances on the ground between two points given in degrees.
 */
final class Geo
{
    /**
     * The mean radius of the Earth, in meters.
     */
    private const float EARTH_RADIUS = 6_371_008.8;

    /**
     * The great-circle distance between two points, by the haversine formula.
     *
     * @param  float  $lat1  The first point's latitude.
     * @param  float  $lng1  The first point's longitude.
     * @param  float  $lat2  The second point's latitude.
     * @param  float  $lng2  The second point's longitude.
     * @return float The distance, in meters.
     */
    public static function meters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        // Convert the differences to radians
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        // Apply the haversine formula
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS * asin(min(1.0, sqrt($a)));
    }

    /**
     * The compass bearing from one point toward another.
     *
     * @param  float  $lat1  The first point's latitude.
     * @param  float  $lng1  The first point's longitude.
     * @param  float  $lat2  The second point's latitude.
     * @param  float  $lng2  The second point's longitude.
     * @return float The initial bearing, in degrees clockwise from north, from 0 up to 360.
     */
    public static function bearing(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        // Apply the initial-bearing formula on the sphere
        $phi1 = deg2rad($lat1);
        $phi2 = deg2rad($lat2);
        $dLng = deg2rad($lng2 - $lng1);
        $degrees = rad2deg(atan2(sin($dLng) * cos($phi2), cos($phi1) * sin($phi2) - sin($phi1) * cos($phi2) * cos($dLng)));

        return fmod($degrees + 360.0, 360.0);
    }
}
