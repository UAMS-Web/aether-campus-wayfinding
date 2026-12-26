<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Statamic\Entries\Entry;
use UAMSWeb\Aether\Campus\Services\BuildingEntranceService;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

/**
 * Plans a walking route between two places in the directory.
 *
 * Only places the directory lists can be a start or a destination, never a
 * free coordinate. A building is reached at an entrance: its step-free one
 * when the route must be step-free, its main one otherwise. Each end may join
 * the walkways at any walkway point (node) within the configured distance, and
 * the shortest way through any of them is taken. The walkways come from the
 * host's path file, read by `PathGraphReader`.
 *
 * @phpstan-import-type Edge from PathGraph
 * @phpstan-import-type Entrance from BuildingEntranceService
 * @phpstan-import-type Leg from Directions
 * @phpstan-import-type Landmark from Directions
 * @phpstan-import-type Step from Directions
 */
final readonly class RoutePlanner
{
    /**
     * The blueprint of a building, whose entrances a route uses.
     */
    private const string BUILDING = 'building';

    /**
     * The shape of a cached graph, part of its cache key: raise it whenever an
     * edge or node gains or loses a key, or a file is read into another graph, so a graph cached in the old shape is read again.
     */
    private const int GRAPH_FORMAT = 3;

    /**
     * @param  PlaceDirectory  $places  The places a route may start or end at.
     * @param  BuildingEntranceService  $entrances  The entrances `aether-campus` keeps on each building.
     * @param  PathGraphReader  $reader  Reads the host's path file.
     * @param  Router  $router  Finds the shortest way through it.
     */
    public function __construct(
        private PlaceDirectory $places,
        private BuildingEntranceService $entrances,
        private PathGraphReader $reader,
        private Router $router,
    ) {}

    /**
     * Plan a route.
     *
     * @param  string  $from  The start's entry id.
     * @param  string  $to  The destination's entry id.
     * @param  bool  $stepFree  Whether the route must avoid steps.
     * @return Route|RouteFailure The route, or why there is none.
     */
    public function plan(string $from, string $to, bool $stepFree): Route|RouteFailure
    {
        // Refuse a route from a place to itself
        if ($from === $to) {
            return new RouteFailure(RouteFailure::SAME_PLACE, 'The start and the destination are the same place. Choose a different destination.');
        }

        // Resolve both ends to points
        $start = $this->end($from, 'start', $stepFree);
        if ($start instanceof RouteFailure) {
            return $start;
        }
        $destination = $this->end($to, 'destination', $stepFree);
        if ($destination instanceof RouteFailure) {
            return $destination;
        }

        // Refuse two places at one point, which leave nothing to walk
        if ($start->lat === $destination->lat && $start->lng === $destination->lng) {
            return new RouteFailure(RouteFailure::SAME_POINT, "{$start->label()} and {$destination->label()} are at the same point on the map, so there is no route to walk between them.");
        }

        // Read the walkways
        $graph = $this->graph();
        if ($graph instanceof RouteFailure) {
            return $graph;
        }

        // Find the way, then explain a failure
        return $this->walk($graph, $start, $destination, $stepFree) ?? $this->failure($graph, $start, $destination, $stepFree);
    }

    /**
     * Resolve one end of the route to a point.
     *
     * @param  string  $id  The place's entry id.
     * @param  string  $role  "start" or "destination", as a message names it.
     * @param  bool  $stepFree  Whether the route must avoid steps.
     */
    private function end(string $id, string $role, bool $stepFree): RouteEnd|RouteFailure
    {
        // Find the place in the directory
        $found = $this->places->find($id);
        if ($found === null) {
            return new RouteFailure(RouteFailure::UNKNOWN_PLACE, "The {$role} is not a place in the directory. Choose one from the list.");
        }
        $place = $found['place'];

        // Use a building's entrance, when it has one with a point
        if ($place->kind === self::BUILDING) {
            $entrance = $this->entrance($found['entry'], $place->title, $role, $stepFree);
            if ($entrance !== null) {
                return new RouteEnd($place->id, $place->title, $entrance['lat'], $entrance['lng'], $entrance['label'], $entrance['note'], $entrance['arrival']);
            }
        }

        // Otherwise use the place's own point
        if ($place->lat === null || $place->lng === null) {
            return new RouteFailure(RouteFailure::NO_COORDINATE, "{$place->title} has no location on the map yet, so no route can {$this->verb($role)} there.");
        }
        $note = $stepFree && $place->kind === self::BUILDING
            ? self::noStepFreeEntrance($place->title, $role, $this->entrances->resolveEntrances(PlaceDirectory::entrancesSource($found['entry'])) ?? [])
            : null;

        return new RouteEnd($place->id, $place->title, $place->lat, $place->lng, null, $note);
    }

    /**
     * The entrance a route uses at a building: a step-free one when the route
     * must be step-free and the building has one, otherwise a main one.
     *
     * @param  Entry  $building  The building.
     * @param  string  $title  Its title.
     * @param  string  $role  "start" or "destination".
     * @param  bool  $stepFree  Whether the route must avoid steps.
     * @return array{lat: float, lng: float, label: ?string, note: ?string, arrival: ?string}|null The entrance, or null when no entrance has a point.
     */
    private function entrance(Entry $building, string $title, string $role, bool $stepFree): ?array
    {
        // Read the entrances, step-free first, then main ones, and keep those that have a point
        $all = $this->entrances->resolveEntrances(PlaceDirectory::entrancesSource($building)) ?? [];
        $entrances = array_values(array_filter($all, static fn (array $entrance): bool => $entrance['map'] !== null));

        // A step-free route takes the first step-free entrance
        if ($stepFree) {
            foreach ($entrances as $entrance) {
                if ($entrance['step_free'] === BuildingEntranceService::YES) {
                    return self::point($entrance, null);
                }
            }
        }

        // Otherwise take the first main entrance, saying when a step-free one was wanted
        $note = $stepFree ? self::noStepFreeEntrance($title, $role, $all) : null;
        foreach ($entrances as $entrance) {
            if ($entrance['is_main']) {
                return self::point($entrance, $note);
            }
        }

        return null;
    }

    /**
     * An entrance as a point with its label.
     *
     * @param  Entrance  $entrance  The entrance, which has a point.
     * @param  ?string  $note  What to say about choosing it.
     * @return array{lat: float, lng: float, label: ?string, note: ?string, arrival: ?string}|null The point, or null when it has none.
     */
    private static function point(array $entrance, ?string $note): ?array
    {
        $map = $entrance['map'];

        return $map === null ? null : [
            'lat' => $map['lat'],
            'lng' => $map['lng'],
            'label' => $entrance['label'] === '' ? null : $entrance['label'],
            'note' => $note,
            'arrival' => $entrance['arrival_description'],
        ];
    }

    /**
     * Read the walkways from the host's path file.
     */
    private function graph(): PathGraph|RouteFailure
    {
        // Without a path file, the site has no routes
        $path = config('aether-campus-wayfinding.routing.paths');
        if (! is_string($path) || trim($path) === '') {
            return new RouteFailure(RouteFailure::UNAVAILABLE, 'Routes are not available on this site yet.');
        }

        // Read it, relative to the application when the path is not absolute,
        // reusing the graph built from the same file while it is unchanged
        $path = trim($path);
        $path = preg_match('#^([A-Za-z]:)?[\\\\/]#', $path) === 1 ? $path : base_path($path);
        try {
            return $this->cached($path);
        } catch (InvalidPathData $invalidPathData) {
            Log::error('The campus path file cannot be used, so no route can be planned.', ['path' => $path, 'error' => $invalidPathData->getMessage()]);

            return new RouteFailure(RouteFailure::UNAVAILABLE, 'Routes are not available right now.');
        }
    }

    /**
     * The graph of a path file, from the cache while the file keeps its
     * modification time and size, so a request does not parse it again.
     *
     * @param  string  $path  The file's path.
     *
     * @throws InvalidPathData When the file cannot be read or holds something that is not a walkway.
     */
    private function cached(string $path): PathGraph
    {
        // Name the file's current version; one that cannot be measured is read, so the reader says why
        clearstatcache(true, $path);
        $modified = is_file($path) ? filemtime($path) : false;
        $size = is_file($path) ? filesize($path) : false;
        if ($modified === false || $size === false) {
            return $this->reader->read($path);
        }
        $key = 'aether-campus-wayfinding:paths:v'.self::GRAPH_FORMAT.':'.sha1("{$path}|{$modified}|{$size}");

        // Rebuild the graph unless the cache holds this version
        $stored = Cache::get($key);
        if (is_array($stored) && is_array($stored['nodes'] ?? null) && is_array($stored['edges'] ?? null)) {
            /** @var array{nodes: array<string, array{lat: float, lng: float, level?: int}>, edges: array<string, list<Edge>>} $stored */
            return new PathGraph($stored['nodes'], $stored['edges']);
        }
        $graph = $this->reader->read($path);
        Cache::forever($key, ['nodes' => $graph->nodes, 'edges' => $graph->edges]);

        return $graph;
    }

    /**
     * Walk from one end to the other, or null when no walkway connects them.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  RouteEnd  $start  Where the route starts.
     * @param  RouteEnd  $destination  Where it ends.
     * @param  bool  $stepFree  Whether it must avoid steps.
     * @param  bool  $describe  Whether to write its steps and notes; a route only checked for leaves them empty.
     */
    private function walk(PathGraph $graph, RouteEnd $start, RouteEnd $destination, bool $stepFree, bool $describe = true): ?Route
    {
        // Join each end to every walkway point it may use, then take the shortest way between any of them
        $within = self::number(config('aether-campus-wayfinding.routing.snap_distance'), 75.0);
        $way = $this->router->shortest(
            $graph,
            $graph->near($start->lat, $start->lng, $within, $stepFree),
            $graph->near($destination->lat, $destination->lng, $within, $stepFree),
            $stepFree,
        );
        if ($way === null) {
            return null;
        }
        $first = $graph->nodes[$way['nodes'][0]];
        $last = $graph->nodes[$way['nodes'][count($way['nodes']) - 1]];
        $toPath = Geo::meters($start->lat, $start->lng, $first['lat'], $first['lng']);
        $fromPath = Geo::meters($destination->lat, $destination->lng, $last['lat'], $last['lng']);

        // Draw the line from the start, along the walkways, to the destination
        $coordinates = [[$start->lng, $start->lat]];
        foreach ($way['nodes'] as $key) {
            $coordinates[] = [$graph->nodes[$key]['lng'], $graph->nodes[$key]['lat']];
        }
        $coordinates[] = [$destination->lng, $destination->lat];

        // Time it at the configured walking speed
        $meters = $way['meters'];
        $speed = self::number(config('aether-campus-wayfinding.routing.walking_speed'), 1.2);

        // Point each step at the line's point where it begins, once repeated points are dropped
        [$line, $at] = self::distinct($coordinates);
        $steps = $describe ? Directions::steps($start, $destination, self::legs($graph, $way['nodes'], $way['edges']), $toPath, $fromPath, $this->landmarks($start, $destination)) : [];
        $steps = array_map(static fn (array $step): array => ['instruction' => $step['instruction'], 'meters' => $step['meters'], 'coordinate' => $at[$step['coordinate']]], $steps);

        return new Route(
            from: $start,
            to: $destination,
            stepFree: $stepFree,
            coordinates: $line,
            meters: (int) round($meters),
            seconds: (int) ceil($meters / $speed),
            steps: $steps,
            notes: $describe ? self::notes($start, $destination, $way['edges']) : [],
        );
    }

    /**
     * Explain why no way was found: a step-free route that does not exist,
     * where one with steps does, is told apart from no route at all.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  RouteEnd  $start  Where the route starts.
     * @param  RouteEnd  $destination  Where it ends.
     * @param  bool  $stepFree  Whether it had to avoid steps.
     */
    private function failure(PathGraph $graph, RouteEnd $start, RouteEnd $destination, bool $stepFree): RouteFailure
    {
        if ($stepFree && $this->walk($graph, $start, $destination, false, false) instanceof Route) {
            return new RouteFailure(RouteFailure::NO_STEP_FREE_ROUTE, "There is no step-free route from {$start->title} to {$destination->title}: every way between them has steps.");
        }

        return new RouteFailure(RouteFailure::NO_ROUTE, "No route connects {$start->title} and {$destination->title}.");
    }

    /**
     * The walkway edges of a way, each with its two ends and the other ways out of its start.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  list<string>  $nodes  The nodes passed, in order.
     * @param  list<Edge>  $edges  The edges between them.
     * @return list<Leg> The legs.
     */
    private static function legs(PathGraph $graph, array $nodes, array $edges): array
    {
        $legs = [];
        foreach ($edges as $index => $edge) {
            $legs[] = [
                'from' => ['lat' => $graph->nodes[$nodes[$index]]['lat'], 'lng' => $graph->nodes[$nodes[$index]]['lng']],
                'to' => ['lat' => $graph->nodes[$nodes[$index + 1]]['lat'], 'lng' => $graph->nodes[$nodes[$index + 1]]['lng']],
                'meters' => $edge['meters'],
                'name' => $edge['name'],
                'steps' => $edge['steps'],
                'surface' => $edge['surface'],
                'slope' => $edge['slope'],
                'branches' => self::branches($graph, $nodes, $index),
            ];
        }

        return $legs;
    }

    /**
     * The headings of the ways out of a node of a route other than the way
     * it came in by and the way it goes on by.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  list<string>  $nodes  The nodes passed, in order.
     * @param  int  $index  The node's place in the route.
     * @return list<float> The headings, in degrees.
     */
    private static function branches(PathGraph $graph, array $nodes, int $index): array
    {
        $node = $graph->nodes[$nodes[$index]];
        $skip = array_filter([$nodes[$index - 1] ?? null, $nodes[$index + 1] ?? null]);
        $headings = [];
        foreach (array_unique(array_column($graph->edges[$nodes[$index]] ?? [], 'to')) as $to) {
            if (! in_array($to, $skip, true) && isset($graph->nodes[$to])) {
                $headings[] = Geo::bearing($node['lat'], $node['lng'], $graph->nodes[$to]['lat'], $graph->nodes[$to]['lng']);
            }
        }

        return $headings;
    }

    /**
     * The places of interest a route may name as passed: every listed one with a point, except its two ends.
     *
     * @param  RouteEnd  $start  Where the route starts.
     * @param  RouteEnd  $destination  Where it ends.
     * @return list<Landmark> The places.
     */
    private function landmarks(RouteEnd $start, RouteEnd $destination): array
    {
        $landmarks = [];
        foreach ($this->places->places([], [PlaceDirectory::BLUEPRINT]) as $place) {
            if ($place->lat !== null && $place->lng !== null && $place->id !== $start->id && $place->id !== $destination->id) {
                $landmarks[] = ['title' => $place->title, 'lat' => $place->lat, 'lng' => $place->lng];
            }
        }

        return $landmarks;
    }

    /**
     * What a person should know before setting out: the choice of each end's
     * point, and whether the way has steps.
     *
     * @param  RouteEnd  $start  Where the route starts.
     * @param  RouteEnd  $destination  Where it ends.
     * @param  list<Edge>  $edges  The walkway edges, in order.
     * @return list<string> The notes.
     */
    private static function notes(RouteEnd $start, RouteEnd $destination, array $edges): array
    {
        $notes = array_values(array_filter([$start->note, $destination->note], static fn (?string $note): bool => $note !== null));
        foreach ($edges as $edge) {
            if ($edge['steps']) {
                $notes[] = 'This route has steps; the steps below say where.';

                break;
            }
        }

        return $notes;
    }

    /**
     * The note for a building a step-free route cannot use a step-free
     * entrance of: none is recorded, or the one recorded has no point.
     *
     * @param  string  $title  The building.
     * @param  string  $role  "start" or "destination".
     * @param  list<Entrance>  $entrances  All its entrances, with or without a point.
     */
    private static function noStepFreeEntrance(string $title, string $role, array $entrances): string
    {
        $ends = ($role === 'start' ? 'starts' : 'ends').' at its main entrance.';
        foreach ($entrances as $entrance) {
            if ($entrance['step_free'] === BuildingEntranceService::YES) {
                return "The step-free entrance of {$title} has no location on the map yet, so the route {$ends}";
            }
        }

        return "No step-free entrance is recorded for {$title}, so the route {$ends}";
    }

    /**
     * The verb a missing-point message uses for an end.
     *
     * @param  string  $role  "start" or "destination".
     */
    private function verb(string $role): string
    {
        return $role === 'start' ? 'start' : 'end';
    }

    /**
     * The line without a point repeated straight after itself, as when an end
     * lies exactly on a walkway point, and where each point of the given line
     * falls on it.
     *
     * @param  list<array{0: float, 1: float}>  $coordinates  The line.
     * @return array{0: list<array{0: float, 1: float}>, 1: list<int>} The line, and the index on it of each given point.
     */
    private static function distinct(array $coordinates): array
    {
        $line = [];
        $at = [];
        foreach ($coordinates as $position) {
            if ($line === [] || $line[array_key_last($line)] !== $position) {
                $line[] = $position;
            }
            $at[] = count($line) - 1;
        }

        return [$line, $at];
    }

    /**
     * A positive number from config, or a default when it is not one.
     *
     * @param  mixed  $value  The configured value.
     * @param  float  $default  The default.
     */
    private static function number(mixed $value, float $default): float
    {
        return is_numeric($value) && (float) $value > 0 ? (float) $value : $default;
    }
}
