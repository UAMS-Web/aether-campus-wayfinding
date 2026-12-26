<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\FloorPlans;

use JsonException;

/**
 * One floor's plan, read from GeoJSON and projected onto a flat drawing.
 *
 * The file is a `FeatureCollection` of `Polygon` and `MultiPolygon` features
 * (rooms and other areas) and `LineString` and `MultiLineString` features
 * (corridors and walls), in longitude and latitude as GeoJSON orders them.
 * A feature may carry a `name` property. `Point` features are allowed and not
 * drawn: the places on the floor come from the place directory. A feature of
 * any other kind, or a coordinate that is not a longitude and latitude, is an
 * error, so a plan is never drawn with part of it silently missing.
 *
 * The drawing maps longitude and latitude straight to x and y, with longitude scaled by
 * the cosine of the plan's middle latitude, which is exact enough across one
 * building. North is up.
 */
final readonly class PlanDrawing
{
    /**
     * The largest plan file read, in bytes.
     */
    public const int MAX_BYTES = 5_000_000;

    /**
     * The version of the cached form; raise it when the shapes change, so a
     * drawing cached by an earlier version is drawn again.
     */
    public const int FORMAT = 1;

    /**
     * The drawing's width in its own units; its height follows the plan's shape.
     */
    public const int WIDTH = 1000;

    /**
     * @param  list<array{kind: 'area'|'line', name: ?string, d: string}>  $shapes  The shapes, as SVG path data, in file order.
     * @param  array{west: float, south: float, east: float, north: float}  $bounds  The plan's extent in degrees.
     * @param  float  $height  The drawing's height in its own units.
     */
    private function __construct(
        public array $shapes,
        public array $bounds,
        public float $height,
    ) {}

    /**
     * Read a plan from the text of a GeoJSON file.
     *
     * @param  string  $json  The file's contents.
     *
     * @throws InvalidPlanData When the text is not a plan this can draw.
     */
    public static function fromGeoJson(string $json): self
    {
        // Refuse a file too large to read on a page request
        if (strlen($json) > self::MAX_BYTES) {
            throw new InvalidPlanData('The plan file is larger than '.self::MAX_BYTES.' bytes.');
        }

        // Decode it as a FeatureCollection
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new InvalidPlanData("The plan file is not valid JSON: {$jsonException->getMessage()}.", 0, $jsonException);
        }
        if (! is_array($data) || ($data['type'] ?? null) !== 'FeatureCollection' || ! is_array($data['features'] ?? null) || ! array_is_list($data['features'])) {
            throw new InvalidPlanData('The plan file is not a GeoJSON FeatureCollection.');
        }

        // Read every drawn feature as rings or lines of points
        $features = [];
        foreach ($data['features'] as $index => $feature) {
            $read = self::feature($feature, $index);
            if ($read !== null) {
                $features[] = $read;
            }
        }
        if ($features === []) {
            throw new InvalidPlanData('The plan file has no Polygon or LineString feature to draw.');
        }

        return self::project($features);
    }

    /**
     * The drawing as plain data, for the cache.
     *
     * @return array{format: int, shapes: list<array{kind: 'area'|'line', name: ?string, d: string}>, bounds: array{west: float, south: float, east: float, north: float}, height: float} The drawing.
     */
    public function toCache(): array
    {
        return ['format' => self::FORMAT, 'shapes' => $this->shapes, 'bounds' => $this->bounds, 'height' => $this->height];
    }

    /**
     * A drawing from what `toCache()` gave, or null when the value is not one
     * in this version's format.
     *
     * @param  mixed  $stored  The cached value.
     */
    public static function fromCache(mixed $stored): ?self
    {
        // Refuse anything not written by this version
        if (! is_array($stored) || ($stored['format'] ?? null) !== self::FORMAT || ! is_array($stored['shapes'] ?? null) || ! is_array($stored['bounds'] ?? null) || ! is_float($stored['height'] ?? null)) {
            return null;
        }

        /** @var array{shapes: list<array{kind: 'area'|'line', name: ?string, d: string}>, bounds: array{west: float, south: float, east: float, north: float}, height: float} $stored */
        return new self($stored['shapes'], $stored['bounds'], $stored['height']);
    }

    /**
     * Where a point falls on the drawing, or null when it is outside the plan.
     *
     * @param  float  $lat  The latitude.
     * @param  float  $lng  The longitude.
     * @return array{x: float, y: float}|null The point in the drawing's units.
     */
    public function locate(float $lat, float $lng): ?array
    {
        // Leave out a point beyond the plan's edges
        $bounds = $this->bounds;
        if ($lat < $bounds['south'] || $lat > $bounds['north'] || $lng < $bounds['west'] || $lng > $bounds['east']) {
            return null;
        }

        return $this->point($lat, $lng);
    }

    /**
     * A point in the drawing's units, whether or not it lies on the plan.
     *
     * @param  float  $lat  The latitude.
     * @param  float  $lng  The longitude.
     * @return array{x: float, y: float} The point.
     */
    public function point(float $lat, float $lng): array
    {
        return self::toDrawing($this->bounds, $this->scale(), $lng, $lat);
    }

    /**
     * The SVG `viewBox` of the drawing.
     */
    public function viewBox(): string
    {
        return '0 0 '.self::WIDTH.' '.self::number($this->height);
    }

    /**
     * Drawing units per degree of longitude, as `toDrawing()` takes it.
     *
     * @return array{x: float, y: float} The scale on each axis.
     */
    private function scale(): array
    {
        return self::scaleFor($this->bounds);
    }

    /**
     * Read one feature as the lists of points it draws.
     *
     * @param  mixed  $feature  The feature.
     * @param  int  $index  Its place in the file, for the error message.
     * @return array{kind: 'area'|'line', name: ?string, parts: list<list<array{0: float, 1: float}>>}|null The feature, or null for a point.
     *
     * @throws InvalidPlanData When the feature cannot be drawn.
     */
    private static function feature(mixed $feature, int $index): ?array
    {
        // Read the geometry and its type
        $where = "Feature {$index} of the plan file";
        $geometry = is_array($feature) ? ($feature['geometry'] ?? null) : null;
        $type = is_array($geometry) ? ($geometry['type'] ?? null) : null;
        $coordinates = is_array($geometry) ? ($geometry['coordinates'] ?? null) : null;
        if (! is_array($feature) || ($feature['type'] ?? null) !== 'Feature' || ! is_string($type) || ! is_array($coordinates)) {
            throw new InvalidPlanData("{$where} is not a GeoJSON Feature with a geometry.");
        }

        // Read the name, which must be text when it is given
        $properties = $feature['properties'] ?? null;
        $name = is_array($properties) ? ($properties['name'] ?? null) : null;
        if ($name !== null && ! is_string($name)) {
            throw new InvalidPlanData("{$where} has a name that is not text.");
        }
        $name = is_string($name) && trim($name) !== '' ? trim($name) : null;

        // Collect the parts each geometry type draws: a polygon's rings, a line's points
        $parts = match ($type) {
            'Point', 'MultiPoint' => null,
            'Polygon', 'MultiLineString' => $coordinates,
            'LineString' => [$coordinates],
            'MultiPolygon' => array_merge(...array_map(static fn (mixed $polygon): array => is_array($polygon) ? $polygon : [null], array_values($coordinates))),
            default => throw new InvalidPlanData("{$where} is a {$type}, which a plan does not draw. Use Polygon, MultiPolygon, LineString or MultiLineString."),
        };
        if ($parts === null) {
            return null;
        }
        if ($parts === []) {
            throw new InvalidPlanData("{$where} has no rings or lines to draw.");
        }

        return [
            'kind' => in_array($type, ['Polygon', 'MultiPolygon'], true) ? 'area' : 'line',
            'name' => $name,
            'parts' => array_map(static fn (mixed $part): array => self::points($part, $where), array_values($parts)),
        ];
    }

    /**
     * Read a list of positions, each a longitude and a latitude.
     *
     * @param  mixed  $part  The positions.
     * @param  string  $where  The feature, for the error message.
     * @return list<array{0: float, 1: float}> The positions.
     *
     * @throws InvalidPlanData When the list holds fewer than two positions, or one that is not a longitude and latitude.
     */
    private static function points(mixed $part, string $where): array
    {
        // Refuse anything that cannot be drawn as a line
        if (! is_array($part) || count($part) < 2) {
            throw new InvalidPlanData("{$where} has a line or ring with fewer than two points.");
        }

        // Keep each position's longitude and latitude
        $points = [];
        foreach ($part as $position) {
            $lng = is_array($position) ? ($position[0] ?? null) : null;
            $lat = is_array($position) ? ($position[1] ?? null) : null;
            if (! is_int($lng) && ! is_float($lng) || ! is_int($lat) && ! is_float($lat) || abs($lng) > 180 || abs($lat) > 90) {
                throw new InvalidPlanData("{$where} has a position that is not a longitude and latitude.");
            }
            $points[] = [(float) $lng, (float) $lat];
        }

        return $points;
    }

    /**
     * Project the features onto a drawing WIDTH units wide.
     *
     * @param  non-empty-list<array{kind: 'area'|'line', name: ?string, parts: list<list<array{0: float, 1: float}>>}>  $features  The features.
     */
    private static function project(array $features): self
    {
        // Find the plan's extent
        $bounds = ['west' => INF, 'south' => INF, 'east' => -INF, 'north' => -INF];
        foreach ($features as $feature) {
            foreach ($feature['parts'] as $part) {
                foreach ($part as [$lng, $lat]) {
                    $bounds = [
                        'west' => min($bounds['west'], $lng),
                        'south' => min($bounds['south'], $lat),
                        'east' => max($bounds['east'], $lng),
                        'north' => max($bounds['north'], $lat),
                    ];
                }
            }
        }

        // Refuse a plan with no width or no height, which has no shape to draw
        if ($bounds['east'] <= $bounds['west'] || $bounds['north'] <= $bounds['south']) {
            throw new InvalidPlanData('The plan file has no extent: every point lies on one line.');
        }

        // Draw each feature as SVG path data, closing an area's rings
        $scale = self::scaleFor($bounds);
        $shapes = [];
        foreach ($features as $feature) {
            $d = [];
            foreach ($feature['parts'] as $part) {
                $commands = [];
                foreach ($part as $i => [$lng, $lat]) {
                    $point = self::toDrawing($bounds, $scale, $lng, $lat);
                    $commands[] = ($i === 0 ? 'M' : 'L').self::number($point['x']).' '.self::number($point['y']);
                }
                $d[] = implode(' ', $commands).($feature['kind'] === 'area' ? ' Z' : '');
            }
            $shapes[] = ['kind' => $feature['kind'], 'name' => $feature['name'], 'd' => implode(' ', $d)];
        }

        return new self($shapes, $bounds, ($bounds['north'] - $bounds['south']) * $scale['y']);
    }

    /**
     * Drawing units per degree on each axis, so the plan is WIDTH units wide
     * and a meter east is as long as a meter north.
     *
     * @param  array{west: float, south: float, east: float, north: float}  $bounds  The plan's extent.
     * @return array{x: float, y: float} The scale on each axis.
     */
    private static function scaleFor(array $bounds): array
    {
        // A degree of longitude is shorter than a degree of latitude by the cosine of the latitude
        $squeeze = cos(deg2rad(($bounds['north'] + $bounds['south']) / 2));
        $x = self::WIDTH / ($bounds['east'] - $bounds['west']);

        return ['x' => $x, 'y' => $x / $squeeze];
    }

    /**
     * A longitude and latitude in drawing units, north up.
     *
     * @param  array{west: float, south: float, east: float, north: float}  $bounds  The plan's extent.
     * @param  array{x: float, y: float}  $scale  Drawing units per degree.
     * @param  float  $lng  The longitude.
     * @param  float  $lat  The latitude.
     * @return array{x: float, y: float} The point.
     */
    private static function toDrawing(array $bounds, array $scale, float $lng, float $lat): array
    {
        return ['x' => ($lng - $bounds['west']) * $scale['x'], 'y' => ($bounds['north'] - $lat) * $scale['y']];
    }

    /**
     * A number for SVG, to one decimal place.
     *
     * @param  float  $value  The number.
     */
    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }
}
