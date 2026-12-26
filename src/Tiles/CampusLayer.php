<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Tiles;

use JsonException;

/**
 * One map layer of a site's campus data, read from a GeoJSON
 * `FeatureCollection` of points, lines and polygons. Positions are projected
 * to the Web Mercator square, x and y from 0 to 1, y southward.
 */
final readonly class CampusLayer
{
    /**
     * The largest data file read, in bytes. Reading a file takes about twenty
     * times its size in memory.
     */
    public const int MAX_BYTES = 5_000_000;

    /**
     * The latitude Web Mercator reaches.
     */
    private const float MAX_LATITUDE = 85.0511;

    /**
     * The geometry types drawn, each as its MVT type (1 point, 2 line, 3 polygon).
     *
     * @var array<string, int>
     */
    private const array TYPES = ['Point' => 1, 'MultiPoint' => 1, 'LineString' => 2, 'MultiLineString' => 2, 'Polygon' => 3, 'MultiPolygon' => 3];

    /**
     * @param  string  $name  The layer's name in the tiles.
     * @param  list<array{type: int, parts: list<list<list<array{0: float, 1: float}>>>, properties: array<string, bool|int|float|string>}>  $features  The features. Each part is a list of rings or a single line of points.
     * @param  array{west: float, south: float, east: float, north: float}  $bounds  The extent in degrees.
     */
    private function __construct(public string $name, public array $features, public array $bounds) {}

    /**
     * Read a layer from a GeoJSON file.
     *
     * @param  string  $name  The layer's name.
     * @param  string  $path  The file.
     *
     * @throws InvalidCampusData When the file cannot be read or holds something that cannot be drawn.
     */
    public static function fromFile(string $name, string $path): self
    {
        // Refuse a file that is missing or too large to hold in memory
        $size = is_file($path) ? filesize($path) : false;
        if ($size === false) {
            throw new InvalidCampusData("There is no data file at {$path}.");
        }
        if ($size > self::MAX_BYTES) {
            throw new InvalidCampusData("{$path} is larger than ".self::MAX_BYTES.' bytes.');
        }

        // Decode it as a FeatureCollection
        try {
            $data = json_decode((string) file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new InvalidCampusData("{$path} is not valid JSON: {$jsonException->getMessage()}.", 0, $jsonException);
        }
        if (! is_array($data) || ($data['type'] ?? null) !== 'FeatureCollection' || ! is_array($data['features'] ?? null)) {
            throw new InvalidCampusData("{$path} is not a GeoJSON FeatureCollection.");
        }

        // Read every feature, and the extent they cover
        $features = [];
        $bounds = ['west' => INF, 'south' => INF, 'east' => -INF, 'north' => -INF];
        foreach (array_values($data['features']) as $index => $feature) {
            $features[] = self::feature($feature, "Feature {$index} of {$path}", $bounds);
        }
        if ($features === []) {
            throw new InvalidCampusData("{$path} has no features.");
        }

        return new self($name, $features, $bounds);
    }

    /**
     * Read one feature.
     *
     * @param  mixed  $feature  The feature.
     * @param  string  $where  The feature, for the error message.
     * @param  array{west: float, south: float, east: float, north: float}  $bounds  The extent, widened to hold the feature.
     * @return array{type: int, parts: list<list<list<array{0: float, 1: float}>>>, properties: array<string, bool|int|float|string>} The feature.
     *
     * @throws InvalidCampusData When the feature cannot be drawn.
     */
    private static function feature(mixed $feature, string $where, array &$bounds): array
    {
        $geometry = is_array($feature) ? ($feature['geometry'] ?? null) : null;
        $name = is_array($geometry) ? ($geometry['type'] ?? null) : null;
        $coordinates = is_array($geometry) ? ($geometry['coordinates'] ?? null) : null;
        if (! is_array($feature) || ! is_string($name) || ! isset(self::TYPES[$name]) || ! is_array($coordinates)) {
            throw new InvalidCampusData("{$where} is not a Feature with a Point, LineString or Polygon geometry, or their Multi forms.");
        }
        $type = self::TYPES[$name];

        // Bring every geometry to a list of parts, each a list of rings or lines
        $raw = match ($name) {
            'Point' => [[[$coordinates]]],
            'MultiPoint' => [[$coordinates]],
            'LineString' => [[$coordinates]],
            'MultiLineString' => array_map(static fn (mixed $line): array => [$line], $coordinates),
            'Polygon' => [$coordinates],
            default => $coordinates,
        };
        $minimum = [1 => 1, 2 => 2, 3 => 4][$type];

        $parts = [];
        foreach ($raw as $rings) {
            if (! is_array($rings) || $rings === []) {
                throw new InvalidCampusData("{$where} has an empty geometry.");
            }
            $part = [];
            foreach ($rings as $ring) {
                if (! is_array($ring) || count($ring) < $minimum) {
                    throw new InvalidCampusData("{$where} has a line or ring with too few points.");
                }
                $points = [];
                foreach ($ring as $position) {
                    $point = self::point($position, $where, $bounds);
                    // Half the world apart, two points are joined the wrong way round
                    if ($type > 1 && $points !== [] && abs($point[0] - $points[count($points) - 1][0]) > 0.5) {
                        throw new InvalidCampusData("{$where} crosses the 180th meridian. Split it into two features there.");
                    }
                    $points[] = $point;
                }
                $part[] = $points;
            }
            $parts[] = $part;
        }
        if ($parts === []) {
            throw new InvalidCampusData("{$where} has an empty geometry.");
        }

        return ['type' => $type, 'parts' => $parts, 'properties' => self::properties($feature['properties'] ?? null, $where)];
    }

    /**
     * Read one position and project it.
     *
     * @param  mixed  $position  The position.
     * @param  string  $where  The feature, for the error message.
     * @param  array{west: float, south: float, east: float, north: float}  $bounds  The extent, widened to hold it.
     * @return array{0: float, 1: float} The projected point.
     *
     * @throws InvalidCampusData When it is not a longitude and latitude the map reaches.
     */
    private static function point(mixed $position, string $where, array &$bounds): array
    {
        $lng = is_array($position) ? ($position[0] ?? null) : null;
        $lat = is_array($position) ? ($position[1] ?? null) : null;
        if (! is_int($lng) && ! is_float($lng) || ! is_int($lat) && ! is_float($lat) || abs($lng) > 180 || abs($lat) > self::MAX_LATITUDE) {
            throw new InvalidCampusData("{$where} has a position that is not a longitude and latitude the map reaches.");
        }
        $bounds = [
            'west' => min($bounds['west'], (float) $lng),
            'south' => min($bounds['south'], (float) $lat),
            'east' => max($bounds['east'], (float) $lng),
            'north' => max($bounds['north'], (float) $lat),
        ];

        return [($lng + 180) / 360, (1 - asinh(tan(deg2rad($lat))) / M_PI) / 2];
    }

    /**
     * A feature's properties as tile values. A null is left out.
     *
     * @param  mixed  $properties  The properties.
     * @param  string  $where  The feature, for the error message.
     * @return array<string, bool|int|float|string> The values by key.
     *
     * @throws InvalidCampusData When a value is a list or an object, which a tile cannot hold.
     */
    private static function properties(mixed $properties, string $where): array
    {
        $values = [];
        foreach (is_array($properties) ? $properties : [] as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (! is_scalar($value)) {
                throw new InvalidCampusData("{$where} has a property \"{$key}\" that is a list or an object. A tile holds text, numbers and true or false.");
            }
            $values[(string) $key] = $value;
        }

        return $values;
    }
}
