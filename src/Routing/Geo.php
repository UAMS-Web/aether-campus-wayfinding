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
     * How far a point is from the side of a stretch, or null when the stretch's
     * nearest point is within a meter of one of its ends.
     *
     * @param  float  $lat  The point's latitude.
     * @param  float  $lng  The point's longitude.
     * @param  array{lat: float, lng: float, level?: int}  $a  One end of the stretch.
     * @param  array{lat: float, lng: float, level?: int}  $b  The other end.
     * @return ?float The distance, in meters.
     */
    public static function beside(float $lat, float $lng, array $a, array $b): ?float
    {
        // Flatten the stretch and the point onto a plane in meters, which is exact enough at this size
        $north = deg2rad(1.0) * self::EARTH_RADIUS;
        $east = $north * cos(deg2rad($a['lat']));
        [$bx, $by] = [($b['lng'] - $a['lng']) * $east, ($b['lat'] - $a['lat']) * $north];
        [$px, $py] = [($lng - $a['lng']) * $east, ($lat - $a['lat']) * $north];
        $length = hypot($bx, $by);
        if ($length < 2.0) {
            return null;
        }

        // Measure how far along the stretch the point stands, then how far off it
        $along = ($px * $bx + $py * $by) / $length;

        return $along < 1.0 || $along > $length - 1.0 ? null : abs($px * $by - $py * $bx) / $length;
    }

    /**
     * Whether a straight way crosses a stretch, more than a centimeter from
     * either end of the way.
     *
     * @param  array{lat: float, lng: float, level?: int}  $from  Where the way starts.
     * @param  array{lat: float, lng: float, level?: int}  $to  Where it ends.
     * @param  array{lat: float, lng: float, level?: int}  $a  One end of the stretch.
     * @param  array{lat: float, lng: float, level?: int}  $b  The other end.
     */
    public static function crosses(array $from, array $to, array $a, array $b): bool
    {
        // Flatten the points onto a plane in meters, measured from the way's start
        $north = deg2rad(1.0) * self::EARTH_RADIUS;
        $east = $north * cos(deg2rad($from['lat']));
        [$x, $y] = [($to['lng'] - $from['lng']) * $east, ($to['lat'] - $from['lat']) * $north];
        [$ax, $ay] = [($a['lng'] - $from['lng']) * $east, ($a['lat'] - $from['lat']) * $north];
        [$bx, $by] = [($b['lng'] - $from['lng']) * $east, ($b['lat'] - $from['lat']) * $north];

        // The stretch's ends must lie on different sides of the way; one on it counts as one side, so a bend there is not missed
        $sideA = $x * $ay - $y * $ax;
        $sideB = $x * $by - $y * $bx;
        if (($sideA > 0.0) === ($sideB > 0.0)) {
            return false;
        }

        // Then measure how far along the way the two meet
        $part = $sideA / ($sideA - $sideB);
        $length = hypot($x, $y);
        $along = (($ax + $part * ($bx - $ax)) * $x + ($ay + $part * ($by - $ay)) * $y) / $length;

        return $along > 0.01 && $along < $length - 0.01;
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
