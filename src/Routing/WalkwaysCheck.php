<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

/**
 * Checks a walkways file before it is uploaded, for the drawing mistakes that
 * leave part of a building out of every route without making the file invalid.
 *
 * It first reads the file as routing does, and again with every feature open,
 * so any fault that would stop routing, now or when a closed feature opens, is
 * reported first and alone. On a valid file it reports, on each
 * level:
 *
 * - a corridor (a line with a `level`) that shares no point with any other
 *   corridor or connector on its level, when the level has anything else;
 * - a corridor's end that stops short of a point of another corridor or
 *   connector on its level, within `NEAR_MISS` meters, without sharing it;
 * - a connector serving a level that has no corridors;
 * - a connector that is not on a point of a corridor on a level it serves;
 * - an entrance whose level has no corridors, or that is not on a point of a
 *   corridor on its level or of an outdoor line;
 * - corridors joined to each other that reach no entrance, so no route goes
 *   in, reported once at the first of them unless that one feature is
 *   already reported as joining nothing.
 *
 * Closed features are checked like open ones: closing one is temporary, and
 * its drawing has to be right when it opens again. Outdoor lines are read
 * only as where an entrance stands; they never join a level.
 */
final readonly class WalkwaysCheck
{
    /**
     * How close, in meters, an unshared end must be to another feature's
     * point to be reported as a near miss.
     */
    public const float NEAR_MISS = 1.0;

    /**
     * @param  PathGraphReader  $reader  The reader routing uses.
     */
    public function __construct(private PathGraphReader $reader = new PathGraphReader) {}

    /**
     * The problems in a walkways file, in feature order; none when it is fine.
     *
     * @param  string  $path  The file's path.
     * @return list<string> The problems, each naming its feature.
     */
    public function problems(string $path): array
    {
        // A file routing cannot read, now or once its closed features open, has that one problem
        $fault = $this->fault($path);
        if ($fault !== null) {
            return [$fault];
        }

        // The reader has checked every feature's shape, so read the indoor features as they are
        [$lines, $connectors, $outdoors] = self::indoorFeatures($path);

        // Which features touch each point of each level
        $touching = [];
        foreach ($lines as $index => $line) {
            foreach ($line['parts'] as $part) {
                foreach ($part as $point) {
                    $touching[PathGraph::key($point['lat'], $point['lng'], $line['level'])][$index] = true;
                }
            }
        }
        foreach ($connectors as $index => $connector) {
            foreach ($connector['levels'] as $level) {
                $touching[PathGraph::key($connector['point']['lat'], $connector['point']['lng'], $level)][$index] = true;
            }
        }

        // Each feature's problems, by feature
        $problems = [];
        foreach ($lines as $index => $line) {
            $problems[$index] = $this->lineProblems($index, $line, $lines, $connectors, $touching);
        }
        foreach ($connectors as $index => $connector) {
            $problems[$index] = $this->connectorProblems($index, $connector, $lines, $outdoors, $touching);
        }

        // Each group of joined corridors that no entrance opens onto
        foreach (self::groups($touching) as $group) {
            $first = min($group);
            $hasLine = array_intersect_key($lines, array_flip($group)) !== [];
            $hasEntrance = array_filter($group, static fn (int $index): bool => isset($connectors[$index]) && $connectors[$index]['entrance']) !== [];
            if (! $hasLine || $hasEntrance || (count($group) === 1 && $problems[$first] !== [])) {
                continue;
            }
            $named = isset($lines[$first]) ? self::name($first, $lines[$first]['name']).' on level '.$lines[$first]['level'] : self::name($first, $connectors[$first]['name']);
            $problems[$first][] = $named.(count($group) === 1 ? ' reaches' : ', and the '.(count($group) - 1).' '.(count($group) === 2 ? 'feature' : 'features').' joined to it, reach').' no entrance, so no route goes in. Join them to the walkways outside with a Point of kind "entrance".';
        }
        ksort($problems);

        return array_merge(...array_values($problems));
    }

    /**
     * The entrance points of a file that match no building's recorded
     * entrance: none is within `RoutePlanner::SAME_DOOR` meters of them, so
     * routing counts them as no building's door. None when the file cannot be
     * read, since `problems()` reports that.
     *
     * @param  string  $path  The file's path.
     * @param  list<array{building: string, label: string, lat: float, lng: float}>  $records  The buildings' recorded entrances with a map point.
     * @return list<string> The problems, each naming its feature, in feature order.
     */
    public function entranceProblems(string $path, array $records): array
    {
        if ($this->fault($path) !== null) {
            return [];
        }

        $problems = [];
        foreach (self::indoorFeatures($path)[1] as $index => $connector) {
            // Only an entrance is matched to a building
            if (! $connector['entrance']) {
                continue;
            }

            // The nearest record, and whether it is near enough to be this door
            $point = $connector['point'];
            $nearest = null;
            foreach ($records as $record) {
                $meters = Geo::meters($point['lat'], $point['lng'], $record['lat'], $record['lng']);
                if ($nearest === null || $meters < $nearest['meters']) {
                    $nearest = ['record' => $record, 'meters' => $meters];
                }
            }
            if ($nearest !== null && $nearest['meters'] <= RoutePlanner::SAME_DOOR) {
                continue;
            }

            $name = self::name($index, $connector['name']);
            if ($nearest === null) {
                $problems[] = "{$name} matches no building's entrance, since no building records an entrance with a map point.";

                continue;
            }
            $record = $nearest['record'];
            $door = $record['label'] === '' ? "an entrance of {$record['building']}" : "{$record['label']} of {$record['building']}";
            $problems[] = "{$name} is ".self::distance($nearest['meters'])." from the nearest building entrance on record, {$door}, so routing counts it as no building's door. Move it within ".self::distance(RoutePlanner::SAME_DOOR).' of that entrance, or correct the map point the building records.';
        }

        return $problems;
    }

    /**
     * Why routing cannot read a file: as it is, or with every feature open,
     * since the reader skips a closed feature without reading the rest of it.
     *
     * @param  string  $path  The file's path.
     * @return ?string The reader's message, naming the file and the feature, or null when it reads.
     */
    private function fault(string $path): ?string
    {
        // The file as routing reads it today
        try {
            $this->reader->read($path);
        } catch (InvalidPathData $invalidPathData) {
            return $invalidPathData->getMessage();
        }

        // The same features with none closed, read from a copy and reported under the file's own path
        /** @var array{features: list<mixed>} $data */
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $copy = (string) tempnam(sys_get_temp_dir(), 'walkways-check-');
        $opened = array_map(static fn (mixed $feature): mixed => is_array($feature) && is_array($feature['properties'] ?? null) ? array_replace($feature, ['properties' => array_diff_key($feature['properties'], ['closed' => true])]) : $feature, $data['features']);
        file_put_contents($copy, json_encode(['type' => 'FeatureCollection', 'features' => $opened], JSON_THROW_ON_ERROR));
        try {
            $this->reader->read($copy);
        } catch (InvalidPathData $invalidPathData) {
            return str_replace($copy, $path, $invalidPathData->getMessage());
        } finally {
            unlink($copy);
        }

        return null;
    }

    /**
     * The problems of one corridor.
     *
     * @param  int  $index  The feature's index.
     * @param  array{level: int, name: ?string, parts: list<list<array{lat: float, lng: float}>>}  $line  The corridor.
     * @param  array<int, array{level: int, name: ?string, parts: list<list<array{lat: float, lng: float}>>}>  $lines  Every corridor.
     * @param  array<int, array{levels: list<int>, name: ?string, point: array{lat: float, lng: float}, entrance: bool}>  $connectors  Every connector.
     * @param  array<string, array<int, true>>  $touching  The features at each point.
     * @return list<string> The problems.
     */
    private function lineProblems(int $index, array $line, array $lines, array $connectors, array $touching): array
    {
        // A corridor alone on its level is the whole network there
        $level = $line['level'];
        $others = self::othersOnLevel($index, $level, $lines, $connectors);
        if ($others === []) {
            return [];
        }

        // A corridor that shares no point with another feature on its level
        $shared = false;
        foreach ($line['parts'] as $part) {
            foreach ($part as $point) {
                $shared = $shared || count($touching[PathGraph::key($point['lat'], $point['lng'], $level)]) > 1;
            }
        }
        $problems = $shared ? [] : [self::name($index, $line['name'])." on level {$level} shares no point with another corridor or connector on that level, so no route reaches it."];

        // Each end that stops just short of another feature's point
        foreach ($line['parts'] as $part) {
            foreach ([$part[0], $part[count($part) - 1]] as $end) {
                if (count($touching[PathGraph::key($end['lat'], $end['lng'], $level)]) > 1) {
                    continue;
                }
                $near = self::nearest($end, $others);
                if ($near !== null && $near['meters'] <= self::NEAR_MISS) {
                    $problems[] = self::name($index, $line['name']).' on level '.$level.' ends '.self::distance($near['meters']).' from a point of '.self::name($near['index'], $near['name']).' without sharing it; move the end onto that point.';
                }
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * The problems of one connector.
     *
     * @param  int  $index  The feature's index.
     * @param  array{levels: list<int>, name: ?string, point: array{lat: float, lng: float}, entrance: bool}  $connector  The connector.
     * @param  array<int, array{level: int, name: ?string, parts: list<list<array{lat: float, lng: float}>>}>  $lines  Every corridor.
     * @param  array<int, array{name: ?string, points: list<array{lat: float, lng: float}>}>  $outdoors  Every outdoor line, with its points.
     * @param  array<string, array<int, true>>  $touching  The features at each point.
     * @return list<string> The problems.
     */
    private function connectorProblems(int $index, array $connector, array $lines, array $outdoors, array $touching): array
    {
        $problems = [];
        $point = $connector['point'];
        foreach ($connector['levels'] as $level) {
            // A level with no corridors at all
            $corridors = array_filter($lines, static fn (array $line): bool => $line['level'] === $level);
            if ($corridors === []) {
                $problems[] = self::name($index, $connector['name']).($connector['entrance'] ? ' opens onto' : ' serves')." level {$level}, which has no corridors.";

                continue;
            }

            // A level whose corridors it is not drawn on
            $here = array_intersect_key($touching[PathGraph::key($point['lat'], $point['lng'], $level)], $corridors);
            if ($here === []) {
                $near = self::nearest($point, array_map(static fn (array $line): array => ['name' => $line['name'], 'points' => array_merge(...$line['parts'])], $corridors));
                $hint = $near === null ? '' : ' The nearest is a point of '.self::name($near['index'], $near['name']).', '.self::distance($near['meters']).' away.';
                $problems[] = self::name($index, $connector['name'])." is not on a point of any corridor on level {$level}, so it joins nothing there.{$hint}";
            }
        }

        // An entrance off every outdoor line
        if ($connector['entrance'] && ! self::onAny($point, $outdoors)) {
            $near = self::nearest($point, $outdoors);
            $hint = $near === null ? '' : ' The nearest is a point of '.self::name($near['index'], $near['name']).', '.self::distance($near['meters']).' away.';
            $problems[] = self::name($index, $connector['name'])." is not on a point of any outdoor walkway, so no route enters through it.{$hint}";
        }

        return $problems;
    }

    /**
     * Whether a point is a point of any of some features, as the reader keys it.
     *
     * @param  array{lat: float, lng: float}  $point  The point.
     * @param  array<int, array{name: ?string, points: list<array{lat: float, lng: float}>}>  $features  The features, by index.
     */
    private static function onAny(array $point, array $features): bool
    {
        $key = PathGraph::key($point['lat'], $point['lng']);
        foreach ($features as $feature) {
            foreach ($feature['points'] as $other) {
                if (PathGraph::key($other['lat'], $other['lng']) === $key) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The groups of indoor features joined through shared points, each a list
     * of feature indices.
     *
     * @param  array<string, array<int, true>>  $touching  The features at each point.
     * @return list<non-empty-list<int>> The groups.
     */
    private static function groups(array $touching): array
    {
        // Join the features at each point, each to the first of them
        $parent = [];
        $root = static function (int $index) use (&$parent): int {
            while ($parent[$index] !== $index) {
                $index = $parent[$index];
            }

            return $index;
        };
        foreach ($touching as $indices) {
            $indices = array_keys($indices);
            foreach ($indices as $index) {
                $parent[$index] ??= $index;
            }
            foreach ($indices as $index) {
                $parent[$root($index)] = $root($indices[0]);
            }
        }

        // Gather each feature under its group's root
        $groups = [];
        foreach (array_keys($parent) as $index) {
            $groups[$root($index)][] = $index;
        }

        return array_values($groups);
    }

    /**
     * The other corridors and connectors on a level, with their points there.
     *
     * @param  int  $index  The feature to leave out.
     * @param  int  $level  The level.
     * @param  array<int, array{level: int, name: ?string, parts: list<list<array{lat: float, lng: float}>>}>  $lines  Every corridor.
     * @param  array<int, array{levels: list<int>, name: ?string, point: array{lat: float, lng: float}, entrance: bool}>  $connectors  Every connector.
     * @return array<int, array{name: ?string, points: list<array{lat: float, lng: float}>}> The features, by index.
     */
    private static function othersOnLevel(int $index, int $level, array $lines, array $connectors): array
    {
        $others = [];
        foreach ($lines as $other => $line) {
            if ($other !== $index && $line['level'] === $level) {
                $others[$other] = ['name' => $line['name'], 'points' => array_merge(...$line['parts'])];
            }
        }
        foreach ($connectors as $other => $connector) {
            if (in_array($level, $connector['levels'], true)) {
                $others[$other] = ['name' => $connector['name'], 'points' => [$connector['point']]];
            }
        }

        return $others;
    }

    /**
     * The feature with a point nearest to a point, and how far that point is.
     *
     * @param  array{lat: float, lng: float}  $point  The point.
     * @param  array<int, array{name: ?string, points: list<array{lat: float, lng: float}>}>  $features  The features, by index.
     * @return array{index: int, name: ?string, meters: float}|null The nearest, or null when there are no features.
     */
    private static function nearest(array $point, array $features): ?array
    {
        $nearest = null;
        foreach ($features as $index => $feature) {
            foreach ($feature['points'] as $other) {
                $meters = Geo::meters($point['lat'], $point['lng'], $other['lat'], $other['lng']);
                if ($nearest === null || $meters < $nearest['meters']) {
                    $nearest = ['index' => $index, 'name' => $feature['name'], 'meters' => $meters];
                }
            }
        }

        return $nearest;
    }

    /**
     * The indoor lines, the connectors and entrances, and the outdoor lines of
     * a file the reader has accepted.
     *
     * @param  string  $path  The file's path.
     * @return array{0: array<int, array{level: int, name: ?string, parts: list<list<array{lat: float, lng: float}>>}>, 1: array<int, array{levels: list<int>, name: ?string, point: array{lat: float, lng: float}, entrance: bool}>, 2: array<int, array{name: ?string, points: list<array{lat: float, lng: float}>}>} The corridors, the connectors and entrances, and the outdoor lines, by feature index.
     */
    private static function indoorFeatures(string $path): array
    {
        /** @var array{features: list<array{properties?: ?array<string, mixed>, geometry: array{type: string, coordinates: mixed}}>} $data */
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        $lines = [];
        $connectors = [];
        $outdoors = [];
        foreach ($data['features'] as $index => $feature) {
            $properties = $feature['properties'] ?? [];
            $name = is_string($properties['name'] ?? null) && trim($properties['name']) !== '' ? trim($properties['name']) : null;
            $geometry = $feature['geometry'];

            // A connector or an entrance: the reader accepted its point and levels, or its level
            if ($geometry['type'] === 'Point') {
                /** @var array{0: float|int, 1: float|int} $position */
                $position = $geometry['coordinates'];
                $entrance = ($properties['kind'] ?? null) === PathGraphReader::ENTRANCE;
                /** @var list<int> $levels */
                $levels = $entrance ? [$properties['level']] : $properties['levels'];
                $connectors[$index] = ['levels' => $levels, 'name' => $name, 'point' => self::point($position), 'entrance' => $entrance];

                continue;
            }

            // A corridor is a line with a level, and an outdoor line has none
            /** @var list<list<array{0: float|int, 1: float|int}>> $parts */
            $parts = $geometry['type'] === 'LineString' ? [$geometry['coordinates']] : $geometry['coordinates'];
            $parts = array_map(static fn (array $part): array => array_map(self::point(...), $part), $parts);
            $level = $properties['level'] ?? null;
            if (is_int($level)) {
                $lines[$index] = ['level' => $level, 'name' => $name, 'parts' => $parts];
            } else {
                $outdoors[$index] = ['name' => $name, 'points' => array_merge(...$parts)];
            }
        }

        return [$lines, $connectors, $outdoors];
    }

    /**
     * A GeoJSON position as a point.
     *
     * @param  array{0: float|int, 1: float|int}  $position  The longitude and latitude.
     * @return array{lat: float, lng: float} The point.
     */
    private static function point(array $position): array
    {
        return ['lat' => (float) $position[1], 'lng' => (float) $position[0]];
    }

    /**
     * A feature as a message names it: its index, and its name when it has one.
     *
     * @param  int  $index  The feature's index.
     * @param  ?string  $name  Its name.
     */
    private static function name(int $index, ?string $name): string
    {
        return "Feature {$index}".($name === null ? '' : " (\"{$name}\")");
    }

    /**
     * A distance in words, to the centimeter.
     *
     * @param  float  $meters  The distance.
     */
    private static function distance(float $meters): string
    {
        return number_format($meters, 2).' m';
    }
}
