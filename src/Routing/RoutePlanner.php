<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use UAMSWeb\Aether\Campus\Services\BuildingEntranceService;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\BuildingFloors;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlan;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanDirectory;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\RouteOnFloors;
use UAMSWeb\Aether\CampusWayfinding\Places\Place;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

/**
 * Plans a walking route between two places in the directory.
 *
 * Only places the directory lists can be a start or a destination, never a
 * free coordinate. A building is reached at an entrance: its step-free one
 * when the route must be step-free, its main one otherwise. A place inside a
 * building with no map point of its own is reached the same way.
 *
 * Each end joins the nearest part of the walkways that holds both ends, within
 * the configured distance: at its nearest walkway point (node), or at the
 * other end of the stretch from it that the place stands beside. A farther
 * point is never joined straight, which could skip the steps of the walkway to
 * it. The walkways come from the host's path file, read by `PathGraphReader`.
 *
 * A point of interest on a floor, with a map point of its own, is reached
 * indoors when the path file has a line on that floor's level near it: the
 * level is the floor plan's Order. It joins that level's nearest walkway
 * point, and the way there goes through an entrance and any connectors.
 *
 * @phpstan-import-type ClosedFeature from PathGraph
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
    public const string BUILDING = 'building';

    /**
     * The shape of a cached graph, part of its cache key: raise it whenever an
     * edge or node gains or loses a key, or a file is read into another graph, so a graph cached in the old shape is read again.
     */
    private const int GRAPH_FORMAT = 6;

    /**
     * How far, in meters, a place on a floor may be from the walkway point it
     * joins. Less than outdoors, so it is not joined through another building.
     */
    private const float INDOOR_REACH = 30.0;

    /**
     * How close, in meters, a path file's entrance must be to a building's to be that one.
     */
    public const float SAME_DOOR = 2.0;

    /**
     * @param  PlaceDirectory  $places  The places a route may start or end at.
     * @param  BuildingEntranceService  $entrances  The entrances `aether-campus` keeps on each building.
     * @param  PathGraphReader  $reader  Reads the host's path file.
     * @param  Router  $router  Finds the shortest way through it.
     * @param  FloorPlanDirectory  $floorPlans  The floors places are on.
     */
    public function __construct(
        private PlaceDirectory $places,
        private BuildingEntranceService $entrances,
        private PathGraphReader $reader,
        private Router $router,
        private FloorPlanDirectory $floorPlans,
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

        // Refuse two ids of one place, such as a building's and the one another package supplies it under
        if ($start->id === $destination->id) {
            return new RouteFailure(RouteFailure::SAME_PLACE, 'The start and the destination are the same place. Choose a different destination.');
        }

        // Refuse two places at one point, which leave nothing to walk
        $same = self::samePoint($start, $destination);
        if ($same instanceof RouteFailure) {
            return $same;
        }

        // Read the walkways
        $graph = $this->graph();
        if ($graph instanceof RouteFailure) {
            return $graph;
        }

        // An end on a floor with no walkway drawn near it is reached outdoors
        $start = self::placed($graph, $start);
        $destination = self::placed($graph, $destination);
        $same = self::samePoint($start, $destination);
        if ($same instanceof RouteFailure) {
            return $same;
        }

        // Find the way, then explain a failure
        return $this->walk($graph, $start, $destination, $stepFree) ?? $this->failure($graph, $start, $destination, $stepFree);
    }

    /**
     * The refusal of two ends at one point on one level, or null when they differ.
     *
     * @param  RouteEnd  $start  Where the route starts.
     * @param  RouteEnd  $destination  Where it ends.
     */
    private static function samePoint(RouteEnd $start, RouteEnd $destination): ?RouteFailure
    {
        return $start->lat === $destination->lat && $start->lng === $destination->lng && $start->level === $destination->level
            ? new RouteFailure(RouteFailure::SAME_POINT, "{$start->label()} and {$destination->label()} are at the same point on the map, so there is no route to walk between them.")
            : null;
    }

    /**
     * An end on its floor when the walkways reach it there, otherwise outdoors,
     * saying so when the walkways go inside near it but not on its floor.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  RouteEnd  $end  The end.
     */
    private static function placed(PathGraph $graph, RouteEnd $end): RouteEnd
    {
        if ($end->level === null || $graph->near($end->lat, $end->lng, self::INDOOR_REACH, false, $end->level) !== []) {
            return $end;
        }
        $drawn = array_any($graph->nodes, static fn (array $node): bool => isset($node['level']) && Geo::meters($end->lat, $end->lng, $node['lat'], $node['lng']) <= self::INDOOR_REACH);

        return $end->outdoors($drawn ? "The floor {$end->title} is on is not mapped yet, so the route does not go to that floor." : null);
    }

    /**
     * The level of the floor a point of interest is on, or null when it is on
     * none or has no map point of its own.
     *
     * @param  Place  $place  The place.
     */
    private function level(Place $place): ?int
    {
        foreach ($place->ownCoordinate ? $this->floorsOf($place->building) : [] as $floor) {
            foreach ($floor->places as $listed) {
                if ($listed->id === $place->id) {
                    return $floor->order;
                }
            }
        }

        return null;
    }

    /**
     * The entrances of the path file that are entrances of some buildings,
     * matched by their point. Where two buildings record one, the one that is
     * not step-free is kept.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  list<string>  $buildings  The buildings' entry ids.
     * @return array<string, Entrance> The building's entrance, by the outdoor node key.
     */
    private function doors(PathGraph $graph, array $buildings): array
    {
        // Read the entrances of each building
        $entrances = [];
        foreach ($buildings as $id) {
            $building = Entries::find(PlaceDirectory::onThisSite($id));
            if ($building instanceof Entry) {
                $entrances = [...$entrances, ...$this->entrances->resolveEntrances(PlaceDirectory::entrancesSource($building)) ?? []];
            }
        }

        // Match each to the path file's entrance at its point
        $doors = [];
        foreach ($entrances === [] ? [] : $graph->entrances() as $key => $point) {
            foreach ($entrances as $entrance) {
                if ($entrance['map'] !== null && ($doors[$key]['step_free'] ?? null) !== BuildingEntranceService::NO && Geo::meters($point['lat'], $point['lng'], $entrance['map']['lat'], $entrance['map']['lng']) <= self::SAME_DOOR) {
                    $doors[$key] = $entrance;
                }
            }
        }

        return $doors;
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

        // Use a building's entrance, when it has one with a point; a supplied place's entry is the building it is
        $building = in_array($place->kind, [self::BUILDING, PlaceDirectory::SUPPLIED], true) ? $found['entry'] : null;
        if ($building instanceof Entry) {
            $entrance = $this->entrance($building, $place->title, $role, $stepFree);
            if ($entrance !== null) {
                return new RouteEnd($place->id, $place->title, $entrance['lat'], $entrance['lng'], $entrance['label'], $entrance['note'], $entrance['arrival']);
            }
        }

        // A place with no point of its own is reached at its building, by a step-free entrance when the route must be step-free
        $name = $place->title;
        if ($stepFree && $place->building !== null && ! $place->ownCoordinate) {
            $around = Entries::find(PlaceDirectory::onThisSite($place->building));
            if ($around instanceof Entry) {
                $building = $around;
                $name = $this->places->find(PlaceDirectory::onThisSite($place->building))['place']->title ?? $name;
                $entrance = $this->entrance($around, $name, $role, true);
                if ($entrance !== null) {
                    return new RouteEnd($place->id, $place->title, $entrance['lat'], $entrance['lng'], $entrance['label'], $entrance['note'], $entrance['arrival'], building: $place->building);
                }
            }
        }

        // Otherwise use the place's own point
        if ($place->lat === null || $place->lng === null) {
            return new RouteFailure(RouteFailure::NO_COORDINATE, "{$place->title} has no location on the map yet, so no route can {$this->verb($role)} there.");
        }
        $note = $stepFree && $building instanceof Entry
            ? self::noStepFreeEntrance($name, $role, $this->entrances->resolveEntrances(PlaceDirectory::entrancesSource($building)) ?? [])
            : null;

        return new RouteEnd($place->id, $place->title, $place->lat, $place->lng, null, $note, level: $this->level($place), building: $place->building);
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
            /** @var array{nodes: array<string, array{lat: float, lng: float, level?: int}>, edges: array<string, list<Edge>>, closedNodes: array<string, array{lat: float, lng: float, level?: int}>, closedEdges: array<string, list<Edge>>, closures: array<int, ClosedFeature>} $stored */
            return new PathGraph($stored['nodes'], $stored['edges'], $stored['closedNodes'], $stored['closedEdges'], closures: $stored['closures']);
        }
        $graph = $this->reader->read($path);
        foreach ($graph->closedFaults as $fault) {
            Log::warning('A closed feature of the campus path file cannot be read, so no route says it goes around it.', ['path' => $path, 'error' => $fault]);
        }
        Cache::forever($key, ['nodes' => $graph->nodes, 'edges' => $graph->edges, 'closedNodes' => $graph->closedNodes, 'closedEdges' => $graph->closedEdges, 'closures' => $graph->closures]);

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
        $found = $this->way($graph, $start, $destination, $stepFree);
        if ($found === null) {
            return null;
        }
        [$way, $doors, $closed] = $found;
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
        $steps = $describe ? Directions::steps($start, $destination, $this->legs($graph, $way['nodes'], $way['edges'], $doors, $start, $destination), $toPath, $fromPath, $this->landmarks($start, $destination), ['lat' => $first['lat'], 'lng' => $first['lng']]) : [];

        // Name the floor of each point of the line, as each step begins on one
        $floors = $this->floors($graph, $way['nodes'], $way['edges'], $start, $destination);
        $steps = array_map(static fn (array $step): array => ['instruction' => $step['instruction'], 'meters' => $step['meters'], 'coordinate' => $at[$step['coordinate']], 'floor' => $floors[$step['coordinate']]], $steps);

        // The building whose floor plans the route is first drawn on: the start's when it starts inside
        $inside = $start->level !== null ? $start : ($destination->level !== null ? $destination : null);

        // Say what the way goes around, in words and as features to draw
        [$around, $closures] = $describe ? $this->around($graph, $way['meters'] + $way['wait'], $start, $destination, $stepFree, [[$way['nodes'][0] => $toPath], [$way['nodes'][count($way['nodes']) - 1] => $fromPath]]) : [[], []];

        return new Route(
            from: $start,
            to: $destination,
            stepFree: $stepFree,
            coordinates: $line,
            meters: (int) round($meters),
            seconds: (int) ceil(($meters + $way['wait']) / $speed),
            steps: $steps,
            notes: $describe ? [...self::notes($start, $destination, $way['edges']), ...($stepFree ? [...$this->joinNotes($graph, $start, $destination, $way['nodes'], $closed), ...self::doorNotes($way['nodes'], $way['edges'], $doors)] : []), ...$around] : [],
            floorLegs: self::floorLegs($graph, $way['nodes'], $start, $destination),
            floorPlansUrl: $describe && $inside?->building !== null ? RouteOnFloors::url($inside->building, $start->id, $destination->id, $stepFree) : null,
            fromFloor: $floors[0],
            toFloor: $floors[count($floors) - 1],
            closures: $closures,
            closureNotes: $around,
        );
    }

    /**
     * The shortest way from one end to the other, with the buildings' entrances
     * the search knew of, or null when no walkway connects them.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  RouteEnd  $start  Where the route starts.
     * @param  RouteEnd  $destination  Where it ends.
     * @param  bool  $stepFree  Whether it must avoid steps.
     * @param  array{0: array<string, float>, 1: array<string, float>}  $also  Points the start and the destination may join as well, each with its distance in meters.
     * @return array{0: array{nodes: list<string>, edges: list<Edge>, meters: float, wait: float}, 1: array<string, Entrance>, 2: array<string, Entrance>}|null The way, the entrances, and those of them it may not use.
     */
    private function way(PathGraph $graph, RouteEnd $start, RouteEnd $destination, bool $stepFree, array $also = [[], []]): ?array
    {
        // Find the walkway points each end may join
        // On a floor, an end joins only the nearest point of its level, of those
        // reached from its own building's entrances when the file has any
        $within = self::number(config('aether-campus-wayfinding.routing.snap_distance'), 75.0);
        $near = function (RouteEnd $end) use ($graph, $within, $stepFree): array {
            if ($end->level === null) {
                return $graph->near($end->lat, $end->lng, $within, $stepFree);
            }
            $near = $graph->near($end->lat, $end->lng, self::INDOOR_REACH, $stepFree, $end->level);
            $inside = [];
            foreach (array_keys($end->building === null ? [] : $this->doors($graph, [$end->building])) as $door) {
                $inside = [...$inside, ...array_column(array_filter($graph->edges[$door] ?? [], static fn (array $edge): bool => ($edge['kind'] ?? null) === PathGraphReader::ENTRANCE), 'to')];
            }
            $own = array_intersect_key($near, $graph->reachable($inside));
            $near = $own === [] ? $near : $own;
            asort($near);

            return array_slice($near, 0, 1, true);
        };
        $starts = $near($start);
        $ends = $near($destination);

        // A step-free route never uses an entrance any building records as not
        // step-free, its own or one it would pass through
        $indoors = $start->level !== null || $destination->level !== null;
        $doors = $indoors ? $this->doors($graph, array_map(static fn (Place $place): string => $place->id, $this->places->places([], [self::BUILDING]))) : [];
        $closed = $stepFree ? array_filter($doors, static fn (array $door): bool => $door['step_free'] === BuildingEntranceService::NO) : [];

        // Take the nearest part of the walkways that holds points of both ends, so a dead end nearest a place cannot hide a route
        $from = [];
        $to = [];
        $least = INF;
        foreach ($graph->parts(array_keys($starts), $stepFree, $indoors, $closed) as $candidate) {
            $first = array_intersect_key($starts, $candidate);
            $last = array_intersect_key($ends, $candidate);
            if ($first !== [] && $last !== [] && min($first) + min($last) < $least) {
                $least = min($first) + min($last);
                $from = $first;
                $to = $last;
            }
        }

        // Join each end where it stands, and at the points another way joined it
        if ($from !== [] && $start->level === null) {
            $from = $graph->joins($start->lat, $start->lng, $from, $indoors, $closed);
        }
        if ($to !== [] && $destination->level === null) {
            $to = $graph->joins($destination->lat, $destination->lng, $to, $indoors, $closed);
        }
        $way = $this->router->shortest($graph, $from + $also[0], $to + $also[1], $stepFree, $indoors, $closed);

        return $way === null ? null : [$way, $doors, $closed];
    }

    /**
     * The closed features a way goes around: those on the shortest way there
     * would be with nothing closed, when that way is shorter.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  float  $cost  What the way taken costs, in meters of walking.
     * @param  RouteEnd  $start  Where the route starts, placed on the walkways as the way taken has it.
     * @param  RouteEnd  $destination  Where it ends, likewise.
     * @param  bool  $stepFree  Whether the route must avoid steps, so only closures usable without them count.
     * @param  array{0: array<string, float>, 1: array<string, float>}  $joined  The points the way taken joined the start and the destination at, each with its distance in meters.
     * @return array{0: list<string>, 1: list<ClosedFeature>} The notes naming them, and each of them in the order that way meets it.
     */
    private function around(PathGraph $graph, float $cost, RouteEnd $start, RouteEnd $destination, bool $stepFree, array $joined): array
    {
        $open = $graph->withClosed();
        if (! $open instanceof PathGraph) {
            return [[], []];
        }
        // Keep each end where the way taken has it, and offer the join it used too, so a
        // closed corridor nearer to a place adds a choice instead of replacing one
        $found = $this->way($open, $start, $destination, $stepFree, $joined);
        if ($found === null || $found[0]['meters'] + $found[0]['wait'] >= $cost - 0.01) {
            return [[], []];
        }

        $notes = [];
        $closures = [];
        foreach ($found[0]['edges'] as $edge) {
            if (isset($edge['closed'])) {
                $closures[$edge['closed']] = $graph->closures[$edge['closed']];
                $what = $edge['name'] === null ? null : "a closure: {$edge['name']}";
                $what ??= match ($edge['kind'] ?? null) {
                    'stairs' => 'closed stairs',
                    'elevator' => 'a closed elevator',
                    'escalator' => 'a closed escalator',
                    'ramp' => 'a closed ramp',
                    PathGraphReader::ENTRANCE => 'a closed entrance',
                    default => 'a closed walkway',
                };
                $notes[] = "This route goes around {$what}.";
            }
        }

        return [array_values(array_unique($notes)), array_values($closures)];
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
            $barrier = $start->level === null && $destination->level === null ? 'steps' : 'steps or an entrance recorded as not step-free';

            return new RouteFailure(RouteFailure::NO_STEP_FREE_ROUTE, "There is no step-free route from {$start->title} to {$destination->title}: every way between them has {$barrier}.");
        }

        return new RouteFailure(RouteFailure::NO_ROUTE, "No route connects {$start->title} and {$destination->title}.");
    }

    /**
     * What a step-free route should say of an end outdoors whose straight way to
     * the walkways may cross steps: it crosses a walkway with steps, closed ones
     * too, or the end is nearer to a walkway point no step-free way leads from to
     * the route, and steps may lie between the two.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  RouteEnd  $start  Where the route starts.
     * @param  RouteEnd  $destination  Where it ends.
     * @param  list<string>  $nodes  The nodes passed, in order.
     * @param  array<string, Entrance>  $closed  The entrances the route may not use, by their outdoor node key.
     * @return list<string> The notes.
     */
    private function joinNotes(PathGraph $graph, RouteEnd $start, RouteEnd $destination, array $nodes, array $closed): array
    {
        $within = self::number(config('aether-campus-wayfinding.routing.snap_distance'), 75.0);
        $notes = [];

        // Take what the route itself could reach: a building it may not go through joins nothing
        $indoors = $start->level !== null || $destination->level !== null;
        $part = $graph->parts([$nodes[0]], true, $indoors, $closed)[0] ?? [];
        $all = $graph->withClosed() ?? $graph;
        foreach ([[$start, $nodes[0]], [$destination, $nodes[count($nodes) - 1]]] as [$end, $joined]) {
            $near = $end->level === null ? $graph->near($end->lat, $end->lng, $within, false) : [];
            asort($near);
            $nearest = array_key_first($near);
            if ($nearest !== null && (! isset($part[$nearest]) || $all->crossesSteps($end->lat, $end->lng, $joined))) {
                $notes[] = "The way between {$end->title} and the walkways may have steps.";
            }
        }

        return $notes;
    }

    /**
     * What a step-free route should know about the entrances it uses: one its
     * building does not record as step-free is said so.
     *
     * @param  list<string>  $nodes  The nodes passed, in order.
     * @param  list<Edge>  $edges  The edges between them.
     * @param  array<string, Entrance>  $doors  The buildings' entrances, by outdoor node key.
     * @return list<string> The notes.
     */
    private static function doorNotes(array $nodes, array $edges, array $doors): array
    {
        $notes = [];
        foreach ($edges as $index => $edge) {
            $door = $doors[$nodes[$index]] ?? $doors[$edge['to']] ?? null;
            if (($edge['kind'] ?? null) === PathGraphReader::ENTRANCE && ($door === null || $door['step_free'] !== BuildingEntranceService::YES)) {
                $name = $edge['name'] ?? ($door === null || $door['label'] === '' ? 'an entrance on this route' : $door['label']);
                $notes[] = ucfirst($name).' is not recorded as step-free.';
            }
        }

        return $notes;
    }

    /**
     * The parts of a way walked on a floor: each run of points on one level,
     * with an end's own point where the way starts or ends inside.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  list<string>  $nodes  The nodes passed, in order.
     * @param  RouteEnd  $start  Where the route starts.
     * @param  RouteEnd  $destination  Where it ends.
     * @return list<array{level: int, points: list<array{lat: float, lng: float}>}> The legs, each with at least two points.
     */
    private static function floorLegs(PathGraph $graph, array $nodes, RouteEnd $start, RouteEnd $destination): array
    {
        $walked = [['lat' => $start->lat, 'lng' => $start->lng, 'level' => $start->level]];
        foreach ($nodes as $key) {
            $walked[] = ['lat' => $graph->nodes[$key]['lat'], 'lng' => $graph->nodes[$key]['lng'], 'level' => $graph->nodes[$key]['level'] ?? null];
        }
        $walked[] = ['lat' => $destination->lat, 'lng' => $destination->lng, 'level' => $destination->level];

        // Group the points by level, and keep the groups that make a line; the point added after the last one closes the last group
        $legs = [];
        $level = null;
        $points = [];
        foreach ([...$walked, ['lat' => 0.0, 'lng' => 0.0, 'level' => null]] as $point) {
            if ($point['level'] !== $level) {
                if ($level !== null && count($points) > 1) {
                    $legs[] = ['level' => $level, 'points' => $points];
                }
                $level = $point['level'];
                $points = [];
            }
            $points[] = ['lat' => $point['lat'], 'lng' => $point['lng']];
        }

        return $legs;
    }

    /**
     * The floor of each point of a way's line as the steps count them: the
     * start, each node, then the destination. A node takes its name from the
     * edge it begins, or from the edge it ends when that one is an entrance
     * or it is the last, so a node beside an entrance is named by the
     * building it is in. The first or last node, with only an entrance beside
     * it, is just inside the door of the end it is next to, and is named as
     * that end is.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  list<string>  $nodes  The nodes passed, in order.
     * @param  list<Edge>  $edges  The edges between them.
     * @param  RouteEnd  $start  Where the route starts.
     * @param  RouteEnd  $destination  Where it ends.
     * @return non-empty-list<?array{level: int, label: string}> The floors, null outdoors.
     */
    private function floors(PathGraph $graph, array $nodes, array $edges, RouteEnd $start, RouteEnd $destination): array
    {
        $names = $this->floorNames($graph, $nodes, $edges, $start, $destination);
        $floor = static fn (?int $level, ?string $label): ?array => $level === null ? null : ['level' => $level, 'label' => $label ?? "Level {$level}"];

        // The ends by their own buildings' floor plans
        $from = $this->floorLabels($start->building);
        $to = $this->floorLabels($destination->building);
        $floors = [$floor($start->level, $start->level === null ? null : $from[$start->level] ?? null)];
        $walkway = static fn (int $index): bool => isset($edges[$index]) && ($edges[$index]['kind'] ?? null) !== PathGraphReader::ENTRANCE;
        foreach ($nodes as $index => $key) {
            $level = $graph->nodes[$key]['level'] ?? null;
            $label = match (true) {
                $level === null || $names === [] => null,
                $walkway($index) => $names[$index]($level),
                $walkway($index - 1) => $names[$index - 1]($level),
                default => ($index === 0 ? $from : $to)[$level] ?? null,
            };
            $floors[] = $floor($level, $label);
        }
        $floors[] = $floor($destination->level, $destination->level === null ? null : $to[$destination->level] ?? null);

        return $floors;
    }

    /**
     * How each edge of a way names a floor: by the floor plans of the building
     * it is in. Before the first entrance the way is in the start's building
     * when that entrance is one of its own, and after the last in the
     * destination's likewise; where that does not say which, as when a way
     * crosses from one building into another indoors, the floor is named by
     * its level.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  list<string>  $nodes  The nodes passed, in order.
     * @param  list<Edge>  $edges  The edges between them.
     * @param  RouteEnd  $start  Where the route starts.
     * @param  RouteEnd  $destination  Where it ends.
     * @return list<Closure(?int): ?string> The floor's name from its level, for each edge.
     */
    private function floorNames(PathGraph $graph, array $nodes, array $edges, RouteEnd $start, RouteEnd $destination): array
    {
        $doors = array_keys(array_filter($edges, static fn (array $edge): bool => ($edge['kind'] ?? null) === PathGraphReader::ENTRANCE));
        $from = $start->level === null ? [] : $this->floorLabels($start->building);
        $to = $destination->level === null ? [] : $this->floorLabels($destination->building);

        // Keep a building's labels only when the entrance next to its end of the way is its own
        $own = function (RouteEnd $end, int $index) use ($graph, $nodes, $edges): bool {
            $theirs = $end->building === null ? [] : $this->doors($graph, [$end->building]);

            return isset($theirs[$nodes[$index]]) || isset($theirs[$edges[$index]['to']]);
        };
        if ($doors !== []) {
            $from = $from === [] || $own($start, $doors[0]) ? $from : [];
            $to = $to === [] || $own($destination, $doors[count($doors) - 1]) ? $to : [];
        }
        $names = [];
        foreach (array_keys($edges) as $index) {
            // With no entrance on the way, both ends are in the same buildings throughout
            $labels = match (true) {
                $doors === [] && $start->building === $destination->building => $from + $to,
                $doors !== [] && $index < $doors[0] => $from,
                $doors !== [] && $index > $doors[count($doors) - 1] => $to,
                default => [],
            };
            $names[] = static fn (?int $level): ?string => $level === null ? null : $labels[$level] ?? "Level {$level}";
        }

        return $names;
    }

    /**
     * The floor labels of a building, by level.
     *
     * @param  ?string  $building  The building's entry id.
     * @return array<int, string> The labels.
     */
    private function floorLabels(?string $building): array
    {
        $labels = [];
        foreach ($this->floorsOf($building) as $floor) {
            $labels[$floor->order] ??= $floor->label;
        }

        return $labels;
    }

    /**
     * A building's floor plans.
     *
     * @param  ?string  $building  The building's entry id.
     * @return list<FloorPlan> The floors, none when the building has no plans.
     */
    private function floorsOf(?string $building): array
    {
        $floors = $building === null ? null : $this->floorPlans->building($building);

        return $floors instanceof BuildingFloors ? $floors->floors : [];
    }

    /**
     * The walkway edges of a way, each with its two ends and the other ways out of its start.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  list<string>  $nodes  The nodes passed, in order.
     * @param  list<Edge>  $edges  The edges between them.
     * @param  array<string, Entrance>  $doors  The buildings' entrances, by outdoor node key.
     * @param  RouteEnd  $start  Where the route starts.
     * @param  RouteEnd  $destination  Where it ends.
     * @return list<Leg> The legs.
     */
    private function legs(PathGraph $graph, array $nodes, array $edges, array $doors, RouteEnd $start, RouteEnd $destination): array
    {
        $floors = $this->floorNames($graph, $nodes, $edges, $start, $destination);
        $legs = [];
        foreach ($edges as $index => $edge) {
            // An entrance without a name in the path file takes the building's label for it
            $kind = $edge['kind'] ?? null;
            $label = $kind === PathGraphReader::ENTRANCE ? ($doors[$nodes[$index]] ?? $doors[$edge['to']] ?? null)['label'] ?? '' : '';
            $legs[] = [
                'from' => ['lat' => $graph->nodes[$nodes[$index]]['lat'], 'lng' => $graph->nodes[$nodes[$index]]['lng']],
                'to' => ['lat' => $graph->nodes[$nodes[$index + 1]]['lat'], 'lng' => $graph->nodes[$nodes[$index + 1]]['lng']],
                'meters' => $edge['meters'],
                'name' => $edge['name'] ?? ($label === '' ? null : $label),
                'kind' => $kind,
                'level' => $graph->nodes[$nodes[$index]]['level'] ?? null,
                'floor' => $floors === [] ? null : $floors[$index]($graph->nodes[$edge['to']]['level'] ?? null),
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
        $walkways = array_filter($graph->edges[$nodes[$index]] ?? [], static fn (array $edge): bool => ! isset($edge['kind']));
        foreach (array_unique(array_column($walkways, 'to')) as $to) {
            if (! in_array($to, $skip, true) && isset($graph->nodes[$to])) {
                $headings[] = Geo::bearing($node['lat'], $node['lng'], $graph->nodes[$to]['lat'], $graph->nodes[$to]['lng']);
            }
        }

        return $headings;
    }

    /**
     * The places of interest a route may name as passed: outdoors every listed
     * one with a point, indoors those with a point of their own on the floors of
     * the buildings the ends are in. Neither end is named.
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

        $buildings = [];
        foreach ([$start, $destination] as $end) {
            if ($end->level !== null && $end->building !== null) {
                $buildings[$end->building] = $end->building;
            }
        }
        foreach ($buildings as $building) {
            foreach ($this->floorsOf($building) as $floor) {
                foreach ($floor->places as $place) {
                    if ($place->ownCoordinate && $place->lat !== null && $place->lng !== null && $place->id !== $start->id && $place->id !== $destination->id) {
                        $landmarks[] = ['title' => $place->title, 'lat' => $place->lat, 'lng' => $place->lng, 'level' => $floor->order];
                    }
                }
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
