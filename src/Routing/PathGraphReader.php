<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

use JsonException;

/**
 * Reads the campus walkways from a GeoJSON file into a graph.
 *
 * The file is a `FeatureCollection` of `LineString` and `MultiLineString`
 * features, one walkway each, drawn so that walkways meet at shared points,
 * and of `Point` connectors.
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
 * Indoors, a line also has a `level`, a whole number: its points join only
 * lines on the same level. A line without one is outdoors. A connector is a
 * `Point` with a `kind` (`stairs`, `elevator`, `escalator` or `ramp`) and
 * `levels`, the two or more levels it serves; it joins them at that point.
 * Stairs and escalators count as steps, and `closed` leaves a connector out.
 *
 * A building is entered through a `Point` with the kind `entrance` and the
 * `level` it opens onto: it joins the outdoor walkway point there to the line
 * on that level there. It counts as steps only when it says `steps`.
 *
 * @phpstan-import-type ClosedFeature from PathGraph
 * @phpstan-import-type Edge from PathGraph
 */
final class PathGraphReader
{
    /**
     * The kind of the point that joins a building's inside to the walkways outside.
     */
    public const string ENTRANCE = 'entrance';

    /**
     * The kinds of connector, each with whether it counts as steps.
     *
     * @var array<string, bool>
     */
    private const array CONNECTORS = ['stairs' => true, 'elevator' => false, 'escalator' => true, 'ramp' => false];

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
        $closed = [];
        foreach ($data['features'] as $index => $feature) {
            $where = "feature {$index} of the path file {$path}";
            $this->add($nodes, $edges, $feature, $where);
            if (is_array($feature) && is_array($feature['properties'] ?? null) && ($feature['properties']['closed'] ?? false) === true) {
                $closed[$index] = [array_replace($feature, ['properties' => array_diff_key($feature['properties'], ['closed' => true])]), $where];
            }
        }

        // Keep apart what each closed feature would add once open. One that cannot
        // be read is left out of that, since no route follows it either way
        $closedNodes = [];
        $closedEdges = [];
        $faults = [];
        $closures = [];
        foreach ($closed as $index => [$feature, $where]) {
            $own = [];
            try {
                $this->add($closedNodes, $own, $feature, $where);
            } catch (InvalidPathData $invalidPathData) {
                $faults[] = $invalidPathData->getMessage();

                continue;
            }
            $closures[$index] = self::closure($feature, $where);
            foreach ($own as $key => $leaving) {
                foreach ($leaving as $edge) {
                    $closedEdges[$key][] = [...$edge, 'closed' => $index];
                }
            }
        }

        return new PathGraph($nodes, $edges, $closedNodes, $closedEdges, $faults, $closures);
    }

    /**
     * The name and geometry a route says of a closed feature, its positions as
     * longitude and latitude.
     *
     * @param  mixed  $feature  The feature, which `add()` has read.
     * @param  string  $where  The feature, as an error message names it.
     * @return ClosedFeature
     *
     * @throws InvalidPathData When a position is not a longitude and latitude in range.
     */
    private static function closure(mixed $feature, string $where): array
    {
        $feature = is_array($feature) ? $feature : [];
        $geometry = is_array($feature['geometry'] ?? null) ? $feature['geometry'] : [];
        $coordinates = is_array($geometry['coordinates'] ?? null) ? $geometry['coordinates'] : [];
        $positions = static fn (mixed $line): array => array_map(static fn (array $point): array => [$point['lng'], $point['lat']], self::positions(is_array($line) ? $line : [], $where));

        return [
            'name' => self::text(is_array($feature['properties'] ?? null) ? $feature['properties'] : [], 'name', $where),
            'geometry' => match ($geometry['type'] ?? null) {
                'Point' => ['type' => 'Point', 'coordinates' => $positions([$coordinates])[0]],
                'MultiLineString' => ['type' => 'MultiLineString', 'coordinates' => array_values(array_map($positions, $coordinates))],
                default => ['type' => 'LineString', 'coordinates' => $positions($coordinates)],
            },
        ];
    }

    /**
     * Add a feature's nodes and edges to a graph; none for a closed one.
     *
     * @param  array<string, array{lat: float, lng: float, level?: int}>  $nodes  The nodes so far.
     * @param  array<string, list<Edge>>  $edges  The edges so far.
     * @param  mixed  $feature  The feature.
     * @param  string  $where  The feature, as an error message names it.
     *
     * @throws InvalidPathData When the feature is neither a walkway nor a connector.
     */
    private function add(array &$nodes, array &$edges, mixed $feature, string $where): void
    {
        if (self::isConnector($feature)) {
            $this->join($nodes, $edges, $feature, $where);

            return;
        }
        foreach ($this->stretches($feature, $where) as [$a, $b, $properties, $level]) {
            $this->connect($nodes, $edges, $a, $b, $properties, $level);
        }
    }

    /**
     * The straight stretches of one walkway, each as its two ends and the
     * walkway's properties; none for a closed walkway.
     *
     * @param  mixed  $feature  The feature.
     * @param  string  $where  The feature, as an error message names it.
     * @return list<array{0: array{lat: float, lng: float}, 1: array{lat: float, lng: float}, 2: array{steps: bool, name: ?string, surface: ?string, slope: ?string}, 3: ?int}> The stretches, each with its level.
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
        $level = $properties['level'] ?? null;
        if ($level !== null && ! is_int($level)) {
            throw new InvalidPathData("The {$where} has a \"level\" property that is not a whole number.");
        }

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
                $stretches[] = [$points[$i - 1], $points[$i], $read, $level];
            }
        }

        return $stretches;
    }

    /**
     * Whether a feature is a connector: a `Point` that says what kind it is, or
     * which levels it serves. Any other point is refused as not a walkway.
     *
     * @param  mixed  $feature  The feature.
     *
     * @phpstan-assert-if-true array{geometry: array<array-key, mixed>, properties: array<array-key, mixed>} $feature
     */
    private static function isConnector(mixed $feature): bool
    {
        return is_array($feature) && ($feature['type'] ?? null) === 'Feature'
            && is_array($feature['geometry'] ?? null) && ($feature['geometry']['type'] ?? null) === 'Point'
            && is_array($feature['properties'] ?? null)
            && (array_key_exists('kind', $feature['properties']) || array_key_exists('levels', $feature['properties']));
    }

    /**
     * Join the levels a connector serves, at its point, with an edge each way
     * between every two of them; none for a closed connector. The edges have no
     * length: what a connector costs is for routing to decide.
     *
     * @param  array<string, array{lat: float, lng: float, level?: int}>  $nodes  The nodes so far.
     * @param  array<string, list<Edge>>  $edges  The edges so far.
     * @param  array{geometry: array<array-key, mixed>, properties: array<array-key, mixed>}  $feature  The connector.
     * @param  string  $where  The feature, as an error message names it.
     */
    private function join(array &$nodes, array &$edges, array $feature, string $where): void
    {
        // Read what the connector is, and the levels it serves
        $properties = $feature['properties'];
        if (self::flag($properties, 'closed', $where)) {
            return;
        }
        $kind = self::text($properties, 'kind', $where);
        if ($kind === self::ENTRANCE) {
            $this->enter($nodes, $edges, $feature, $where);

            return;
        }
        if ($kind === null || ! isset(self::CONNECTORS[$kind])) {
            throw new InvalidPathData("The {$where} is a connector whose \"kind\" is not one of ".implode(', ', [...array_keys(self::CONNECTORS), self::ENTRANCE]).'.');
        }
        $levels = $properties['levels'] ?? null;
        if (! is_array($levels) || ! array_is_list($levels) || array_filter($levels, is_int(...)) !== $levels || count(array_unique($levels)) < 2 || count(array_unique($levels)) !== count($levels)) {
            throw new InvalidPathData("The {$where} is a connector whose \"levels\" is not a list of two or more different whole numbers.");
        }
        $name = self::text($properties, 'name', $where);
        [$point] = self::positions([$feature['geometry']['coordinates'] ?? null], $where);

        // Add the point on each level, and an edge each way between every two
        foreach ($levels as $level) {
            $nodes[PathGraph::key($point['lat'], $point['lng'], $level)] ??= $point + ['level' => $level];
        }
        foreach ($levels as $from) {
            foreach ($levels as $to) {
                if ($from !== $to) {
                    $edges[PathGraph::key($point['lat'], $point['lng'], $from)][] = ['to' => PathGraph::key($point['lat'], $point['lng'], $to), 'meters' => 0.0, 'steps' => self::CONNECTORS[$kind], 'name' => $name, 'surface' => null, 'slope' => null, 'kind' => $kind];
                }
            }
        }
    }

    /**
     * Join the outdoor point of an entrance to the same point on the level it
     * opens onto, with an edge each way.
     *
     * @param  array<string, array{lat: float, lng: float, level?: int}>  $nodes  The nodes so far.
     * @param  array<string, list<Edge>>  $edges  The edges so far.
     * @param  array{geometry: array<array-key, mixed>, properties: array<array-key, mixed>}  $feature  The entrance.
     * @param  string  $where  The feature, as an error message names it.
     */
    private function enter(array &$nodes, array &$edges, array $feature, string $where): void
    {
        // Read the level it opens onto, and the point
        $properties = $feature['properties'];
        $level = $properties['level'] ?? null;
        if (! is_int($level)) {
            throw new InvalidPathData("The {$where} is an entrance without a \"level\" that is a whole number.");
        }
        $steps = self::flag($properties, 'steps', $where);
        $name = self::text($properties, 'name', $where);
        [$point] = self::positions([$feature['geometry']['coordinates'] ?? null], $where);

        // Add the point outdoors and on the level, and an edge each way between them
        $outside = PathGraph::key($point['lat'], $point['lng']);
        $inside = PathGraph::key($point['lat'], $point['lng'], $level);
        $nodes[$outside] ??= $point;
        $nodes[$inside] ??= $point + ['level' => $level];
        foreach ([[$outside, $inside], [$inside, $outside]] as [$from, $to]) {
            $edges[$from][] = ['to' => $to, 'meters' => 0.0, 'steps' => $steps, 'name' => $name, 'surface' => null, 'slope' => null, 'kind' => self::ENTRANCE];
        }
    }

    /**
     * Join two points with an edge each way, adding them as nodes.
     *
     * @param  array<string, array{lat: float, lng: float, level?: int}>  $nodes  The nodes so far.
     * @param  array<string, list<Edge>>  $edges  The edges so far.
     * @param  array{lat: float, lng: float}  $a  One end.
     * @param  array{lat: float, lng: float}  $b  The other end.
     * @param  array{steps: bool, name: ?string, surface: ?string, slope: ?string}  $properties  The walkway's properties.
     * @param  ?int  $level  The walkway's level, or null outdoors.
     */
    private function connect(array &$nodes, array &$edges, array $a, array $b, array $properties, ?int $level): void
    {
        // Skip a stretch whose ends share a node
        $from = PathGraph::key($a['lat'], $a['lng'], $level);
        $to = PathGraph::key($b['lat'], $b['lng'], $level);
        if ($from === $to) {
            return;
        }

        // Add both ends and an edge each way
        $floor = $level === null ? [] : ['level' => $level];
        $nodes[$from] ??= $a + $floor;
        $nodes[$to] ??= $b + $floor;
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

        return self::positions($line, $where);
    }

    /**
     * Read positions, each a longitude and a latitude, in range.
     *
     * @param  array<array-key, mixed>  $line  The positions.
     * @param  string  $where  The feature, as an error message names it.
     * @return list<array{lat: float, lng: float}> The points.
     */
    private static function positions(array $line, string $where): array
    {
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
