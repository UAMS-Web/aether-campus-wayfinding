<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

use Illuminate\Support\Facades\Log;
use Statamic\Entries\Entry;
use UAMSWeb\Aether\Campus\Services\BuildingEntranceService;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

/**
 * Plans a walking route between two places in the directory.
 *
 * Only places the directory lists can be a start or a destination, never a
 * free coordinate. A building is reached at an entrance: its step-free one
 * when the route must be step-free, its main one otherwise. Each end joins the
 * walkways at their nearest point, within the configured distance, and the
 * walkways come from the host's path file, read by `PathGraphReader`.
 *
 * @phpstan-import-type Edge from PathGraph
 * @phpstan-import-type Entrance from BuildingEntranceService
 */
final readonly class RoutePlanner
{
    /**
     * The blueprint of a building, whose entrances a route uses.
     */
    private const string BUILDING = 'building';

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
        $note = $stepFree && $place->kind === self::BUILDING ? self::noStepFreeEntrance($place->title, $role) : null;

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
        // Read the entrances that have a point, step-free first, then main ones
        $entrances = array_values(array_filter(
            $this->entrances->resolveEntrances($building) ?? [],
            static fn (array $entrance): bool => $entrance['map'] !== null,
        ));

        // A step-free route takes the first step-free entrance
        if ($stepFree) {
            foreach ($entrances as $entrance) {
                if ($entrance['step_free'] === BuildingEntranceService::YES) {
                    return self::point($entrance, null);
                }
            }
        }

        // Otherwise take the first main entrance, saying when a step-free one was wanted
        $note = $stepFree ? self::noStepFreeEntrance($title, $role) : null;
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

        // Read it, relative to the application when the path is not absolute
        $path = trim($path);
        $path = preg_match('#^([A-Za-z]:)?[\\\\/]#', $path) === 1 ? $path : base_path($path);
        try {
            return $this->reader->read($path);
        } catch (InvalidPathData $invalidPathData) {
            Log::error('The campus path file cannot be used, so no route can be planned.', ['path' => $path, 'error' => $invalidPathData->getMessage()]);

            return new RouteFailure(RouteFailure::UNAVAILABLE, 'Routes are not available right now.');
        }
    }

    /**
     * Walk from one end to the other, or null when no walkway connects them.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  RouteEnd  $start  Where the route starts.
     * @param  RouteEnd  $destination  Where it ends.
     * @param  bool  $stepFree  Whether it must avoid steps.
     */
    private function walk(PathGraph $graph, RouteEnd $start, RouteEnd $destination, bool $stepFree): ?Route
    {
        // Join each end to the nearest walkway point it may use
        $within = self::number(config('aether-campus-wayfinding.routing.snap_distance'), 75.0);
        $first = $graph->nearest($start->lat, $start->lng, $within, $stepFree);
        $last = $graph->nearest($destination->lat, $destination->lng, $within, $stepFree);
        if ($first === null || $last === null) {
            return null;
        }

        // Find the shortest way between those points
        $way = $this->router->shortest($graph, $first['key'], $last['key'], $stepFree);
        if ($way === null) {
            return null;
        }

        // Draw the line from the start, along the walkways, to the destination
        $coordinates = [[$start->lng, $start->lat]];
        foreach ($way['nodes'] as $key) {
            $coordinates[] = [$graph->nodes[$key]['lng'], $graph->nodes[$key]['lat']];
        }
        $coordinates[] = [$destination->lng, $destination->lat];

        // Measure it, and time it at the configured walking speed
        $meters = $first['meters'] + array_sum(array_column($way['edges'], 'meters')) + $last['meters'];
        $speed = self::number(config('aether-campus-wayfinding.routing.walking_speed'), 1.2);

        return new Route(
            from: $start,
            to: $destination,
            stepFree: $stepFree,
            coordinates: self::distinct($coordinates),
            meters: (int) round($meters),
            seconds: (int) ceil($meters / $speed),
            steps: self::steps($start, $destination, $way['edges'], $first['meters'], $last['meters']),
            notes: array_values(array_filter([$start->note, $destination->note], static fn (?string $note): bool => $note !== null)),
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
        if ($stepFree && $this->walk($graph, $start, $destination, false) instanceof Route) {
            return new RouteFailure(RouteFailure::NO_STEP_FREE_ROUTE, "There is no step-free route from {$start->title} to {$destination->title}: every way between them has steps.");
        }

        return new RouteFailure(RouteFailure::NO_ROUTE, "No route connects {$start->title} and {$destination->title}.");
    }

    /**
     * The route's steps: where to start, each named stretch of walkway, and
     * where to arrive. Stretches in a row with the same name and the same steps
     * are walked as one, and the short walks to and from the walkways count
     * toward the first and last.
     *
     * @param  RouteEnd  $start  Where the route starts.
     * @param  RouteEnd  $destination  Where it ends.
     * @param  list<Edge>  $edges  The walkway edges, in order.
     * @param  float  $toPath  The meters from the start to the walkways.
     * @param  float  $fromPath  The meters from the walkways to the destination.
     * @return list<array{instruction: string, meters: int}> The steps.
     */
    private static function steps(RouteEnd $start, RouteEnd $destination, array $edges, float $toPath, float $fromPath): array
    {
        // Join the edges into stretches of one name and one kind
        /** @var list<array{name: ?string, steps: bool, meters: float}> $stretches */
        $stretches = [];
        $current = null;
        foreach ($edges as $edge) {
            if ($current !== null && $current['name'] === $edge['name'] && $current['steps'] === $edge['steps']) {
                $current['meters'] += $edge['meters'];

                continue;
            }
            if ($current !== null) {
                $stretches[] = $current;
            }
            $current = ['name' => $edge['name'], 'steps' => $edge['steps'], 'meters' => $edge['meters']];
        }
        $stretches[] = $current ?? ['name' => null, 'steps' => false, 'meters' => 0.0];

        // Say each stretch in words, between the start and the arrival, counting the
        // walks to and from the walkways in the first and last stretches
        $steps = [['instruction' => "Start at {$start->label()}.", 'meters' => 0]];
        $last = count($stretches) - 1;
        foreach ($stretches as $index => $stretch) {
            $meters = (int) round($stretch['meters'] + ($index === 0 ? $toPath : 0.0) + ($index === $last ? $fromPath : 0.0));
            $along = $stretch['name'] === null ? '' : " along {$stretch['name']}";
            $steps[] = ['instruction' => "Walk {$meters} m{$along}.".($stretch['steps'] ? ' This part has steps.' : ''), 'meters' => $meters];
        }
        $steps[] = ['instruction' => "Arrive at {$destination->label()}.", 'meters' => 0];

        return $steps;
    }

    /**
     * The note for a building with no recorded step-free entrance.
     *
     * @param  string  $title  The building.
     * @param  string  $role  "start" or "destination".
     */
    private static function noStepFreeEntrance(string $title, string $role): string
    {
        return "No step-free entrance is recorded for {$title}, so the route ".($role === 'start' ? 'starts' : 'ends').' at its main entrance.';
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
     * lies exactly on a walkway point.
     *
     * @param  list<array{0: float, 1: float}>  $coordinates  The line.
     * @return list<array{0: float, 1: float}> The line.
     */
    private static function distinct(array $coordinates): array
    {
        $line = [];
        foreach ($coordinates as $position) {
            if ($line === [] || $line[array_key_last($line)] !== $position) {
                $line[] = $position;
            }
        }

        return $line;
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
