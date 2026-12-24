<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

use JsonException;

/**
 * Reads the campus walkways from a GeoJSON file into a graph.
 *
 * The file is a `FeatureCollection` of `LineString` and `MultiLineString`
 * features, one walkway each, drawn so that walkways meet at shared points.
 * Each feature's properties may say:
 *
 * - `name`: what the walkway is called, used in the route's steps;
 * - `steps`: `true` when the walkway has steps, which a step-free route avoids;
 * - `surface`: what the walkway is made of, which the steps mention;
 * - `slope`: how steep it is, in words such as "gentle" or "steep", which the steps mention;
 * - `closed`: `true` to leave the walkway out of every route.
 *
 * A property of the wrong type is an error rather than a default, so a
 * walkway with steps is never read as step-free.
 *
 * @phpstan-import-type Edge from PathGraph
 */
final class PathGraphReader
{
    /**
     * Read a path file.
     *
     * @param  string  $path  The file's path.
     * @return PathGraph The walkways as a graph.
     *
     * @throws InvalidPathData When the file cannot be read or holds something that is not a walkway.
     */
    public function read(string $path): PathGraph
    {
        // Read the file
        $contents = is_file($path) && is_readable($path) ? file_get_contents($path) : false;
        if ($contents === false) {
            throw new InvalidPathData("The path file {$path} cannot be read.");
        }

        // Decode it as JSON
        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new InvalidPathData("The path file {$path} is not valid JSON: {$jsonException->getMessage()}.", 0, $jsonException);
        }
        if (! is_array($data) || ($data['type'] ?? null) !== 'FeatureCollection' || ! is_array($data['features'] ?? null) || ! array_is_list($data['features'])) {
            throw new InvalidPathData("The path file {$path} is not a GeoJSON FeatureCollection.");
        }

        // Add each walkway's stretches to the graph
        $nodes = [];
        $edges = [];
        foreach ($data['features'] as $index => $feature) {
            foreach ($this->stretches($feature, "feature {$index} of the path file {$path}") as [$a, $b, $properties]) {
                $this->connect($nodes, $edges, $a, $b, $properties);
            }
        }

        return new PathGraph($nodes, $edges);
    }

    /**
     * The straight stretches of one walkway, each as its two ends and the
     * walkway's properties; none for a closed walkway.
     *
     * @param  mixed  $feature  The feature.
     * @param  string  $where  The feature, as an error message names it.
     * @return list<array{0: array{lat: float, lng: float}, 1: array{lat: float, lng: float}, 2: array{steps: bool, name: ?string, surface: ?string, slope: ?string}}> The stretches.
     */
    private function stretches(mixed $feature, string $where): array
    {
        // Read the feature's geometry and properties
        if (! is_array($feature) || ($feature['type'] ?? null) !== 'Feature' || ! is_array($feature['geometry'] ?? null)) {
            throw new InvalidPathData("The {$where} is not a GeoJSON Feature with a geometry.");
        }
        $properties = $feature['properties'] ?? [];
        if (! is_array($properties)) {
            throw new InvalidPathData("The {$where} has properties that are not an object.");
        }

        // Leave a closed walkway out
        if (self::flag($properties, 'closed', $where)) {
            return [];
        }
        $read = [
            'steps' => self::flag($properties, 'steps', $where),
            'name' => self::text($properties, 'name', $where),
            'surface' => self::text($properties, 'surface', $where),
            'slope' => self::text($properties, 'slope', $where),
        ];

        // Read its lines: one for a LineString, several for a MultiLineString
        $geometry = $feature['geometry'];
        $lines = match ($geometry['type'] ?? null) {
            'LineString' => [$geometry['coordinates'] ?? null],
            'MultiLineString' => is_array($geometry['coordinates'] ?? null) ? $geometry['coordinates'] : [null],
            default => throw new InvalidPathData("The {$where} is not a LineString or a MultiLineString, so it is not a walkway."),
        };

        // Pair each point with the next
        $stretches = [];
        foreach ($lines as $line) {
            $points = self::points($line, $where);
            for ($i = 1, $count = count($points); $i < $count; $i++) {
                $stretches[] = [$points[$i - 1], $points[$i], $read];
            }
        }

        return $stretches;
    }

    /**
     * Join two points with an edge each way, adding them as nodes.
     *
     * @param  array<string, array{lat: float, lng: float}>  $nodes  The nodes so far.
     * @param  array<string, list<Edge>>  $edges  The edges so far.
     * @param  array{lat: float, lng: float}  $a  One end.
     * @param  array{lat: float, lng: float}  $b  The other end.
     * @param  array{steps: bool, name: ?string, surface: ?string, slope: ?string}  $properties  The walkway's properties.
     */
    private function connect(array &$nodes, array &$edges, array $a, array $b, array $properties): void
    {
        // Skip a stretch whose ends share a node
        $from = PathGraph::key($a['lat'], $a['lng']);
        $to = PathGraph::key($b['lat'], $b['lng']);
        if ($from === $to) {
            return;
        }

        // Add both ends and an edge each way
        $nodes[$from] ??= $a;
        $nodes[$to] ??= $b;
        $meters = Geo::meters($a['lat'], $a['lng'], $b['lat'], $b['lng']);
        $edges[$from][] = ['to' => $to, 'meters' => $meters, ...$properties];
        $edges[$to][] = ['to' => $from, 'meters' => $meters, ...$properties];
    }

    /**
     * The points of one line, which needs at least two.
     *
     * @param  mixed  $line  The line's coordinates.
     * @param  string  $where  The feature, as an error message names it.
     * @return list<array{lat: float, lng: float}> The points.
     */
    private static function points(mixed $line, string $where): array
    {
        // A line is a list of at least two positions
        if (! is_array($line) || ! array_is_list($line) || count($line) < 2) {
            throw new InvalidPathData("The {$where} has a line with fewer than two points.");
        }

        // Each position is a longitude and a latitude, in range
        $points = [];
        foreach ($line as $position) {
            $lng = is_array($position) ? ($position[0] ?? null) : null;
            $lat = is_array($position) ? ($position[1] ?? null) : null;
            if (! is_int($lng) && ! is_float($lng) || ! is_int($lat) && ! is_float($lat) || abs($lng) > 180 || abs($lat) > 90) {
                throw new InvalidPathData("The {$where} has a point that is not a longitude and latitude in range.");
            }
            $points[] = ['lat' => (float) $lat, 'lng' => (float) $lng];
        }

        return $points;
    }

    /**
     * A true-or-false property, false when it is missing or null.
     *
     * @param  array<array-key, mixed>  $properties  The feature's properties.
     * @param  string  $name  The property.
     * @param  string  $where  The feature, as an error message names it.
     */
    private static function flag(array $properties, string $name, string $where): bool
    {
        $value = $properties[$name] ?? false;
        if (! is_bool($value)) {
            throw new InvalidPathData("The {$where} has a \"{$name}\" property that is not true or false.");
        }

        return $value;
    }

    /**
     * A text property, null when it is missing, null or blank.
     *
     * @param  array<array-key, mixed>  $properties  The feature's properties.
     * @param  string  $name  The property.
     * @param  string  $where  The feature, as an error message names it.
     */
    private static function text(array $properties, string $name, string $where): ?string
    {
        $value = $properties[$name] ?? null;
        if ($value !== null && ! is_string($value)) {
            throw new InvalidPathData("The {$where} has a \"{$name}\" property that is not text.");
        }
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : $value;
    }
}
