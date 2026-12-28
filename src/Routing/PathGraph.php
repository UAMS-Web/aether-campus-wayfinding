<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

/**
 * The walkways a route can follow, as nodes joined by edges.
 *
 * A node is a point where walkways meet or bend, keyed by its coordinate and,
 * indoors, its level. Each edge is one straight stretch between two nodes,
 * stored in both directions, with its length and what the path file says about
 * it, or a connector between two levels, which has its `kind`.
 *
 * What closed features would add is kept apart, so no route follows it; only
 * `withClosed()` joins it in, each of its edges naming its feature as `closed`.
 *
 * @phpstan-type Edge array{to: string, meters: float, steps: bool, name: ?string, surface: ?string, slope: ?string, kind?: string, closed?: int}
 * @phpstan-type ClosedFeature array{name: ?string, geometry: array{type: 'LineString', coordinates: list<array{0: float, 1: float}>}|array{type: 'MultiLineString', coordinates: list<list<array{0: float, 1: float}>>}|array{type: 'Point', coordinates: array{0: float, 1: float}}}
 */
final readonly class PathGraph
{
    /**
     * @param  array<string, array{lat: float, lng: float, level?: int}>  $nodes  The nodes, by key.
     * @param  array<string, list<Edge>>  $edges  The edges leaving each node, by the node's key.
     * @param  array<string, array{lat: float, lng: float, level?: int}>  $closedNodes  The nodes of closed features, by key.
     * @param  array<string, list<Edge>>  $closedEdges  The edges of closed features, by the key of the node each leaves.
     * @param  list<string>  $closedFaults  Why each closed feature that could not be read was left out of those.
     * @param  array<int, ClosedFeature>  $closures  The name and GeoJSON geometry of each closed feature read, by the `closed` of its edges.
     */
    public function __construct(
        public array $nodes,
        public array $edges,
        public array $closedNodes = [],
        public array $closedEdges = [],
        public array $closedFaults = [],
        public array $closures = [],
    ) {}

    /**
     * The walkways as they would be with nothing closed, to see what a route
     * goes around; null when nothing is closed. Never a route's own graph.
     */
    public function withClosed(): ?self
    {
        if ($this->closedEdges === []) {
            return null;
        }
        $edges = $this->edges;
        foreach ($this->closedEdges as $key => $closed) {
            $edges[$key] = [...$edges[$key] ?? [], ...$closed];
        }

        return new self($this->nodes + $this->closedNodes, $edges);
    }

    /**
     * The key a node at a coordinate has, to seven decimal places (about a
     * centimeter), so walkways drawn to the same point share a node.
     *
     * @param  float  $lat  The latitude.
     * @param  float  $lng  The longitude.
     * @param  ?int  $level  The level indoors, or null outdoors.
     * @return string The node key.
     */
    public static function key(float $lat, float $lng, ?int $level = null): string
    {
        return sprintf('%.7F,%.7F', $lat, $lng).($level === null ? '' : ",{$level}");
    }

    /**
     * The nodes within a distance of a point, each with its distance. A place
     * joins the walkways only at a node, never partway along a stretch, so a
     * walkway needs a point within that distance of every place it serves. Only
     * nodes on the asked level are offered, or outdoor ones when none is, and
     * none that only an entrance leaves.
     *
     * @param  float  $lat  The point's latitude.
     * @param  float  $lng  The point's longitude.
     * @param  float  $within  The farthest a node may be, in meters.
     * @param  bool  $stepFree  Whether to consider only nodes a step-free edge leaves.
     * @param  ?int  $level  The level indoors, or null outdoors.
     * @return array<string, float> The distance in meters to each node close enough, by the node's key.
     */
    public function near(float $lat, float $lng, float $within, bool $stepFree, ?int $level = null): array
    {
        // Measure every node that a route of this kind could leave
        $near = [];
        foreach ($this->nodes as $key => $node) {
            if (($node['level'] ?? null) !== $level || ! $this->hasWalkableEdge($key, $stepFree)) {
                continue;
            }
            $meters = Geo::meters($lat, $lng, $node['lat'], $node['lng']);
            if ($meters <= $within) {
                $near[$key] = $meters;
            }
        }

        return $near;
    }

    /**
     * Whether an edge other than an entrance leaves a node, a step-free one
     * when steps are to be avoided.
     *
     * @param  string  $key  The node's key.
     * @param  bool  $stepFree  Whether steps are to be avoided.
     */
    private function hasWalkableEdge(string $key, bool $stepFree): bool
    {
        return array_any($this->edges[$key] ?? [], static fn (array $edge): bool => ($edge['kind'] ?? null) !== PathGraphReader::ENTRANCE && (! $stepFree || ! $edge['steps']));
    }

    /**
     * The nodes that can be reached from some nodes without going through an
     * entrance.
     *
     * @param  list<string>  $from  The node keys to start at.
     * @return array<string, true> The nodes reached, those started at included, as keys.
     */
    public function reachable(array $from): array
    {
        $reached = array_fill_keys($from, true);
        while ($from !== []) {
            foreach ($this->edges[array_pop($from)] ?? [] as $edge) {
                if (($edge['kind'] ?? null) !== PathGraphReader::ENTRANCE && ! isset($reached[$edge['to']])) {
                    $reached[$edge['to']] = true;
                    $from[] = $edge['to'];
                }
            }
        }

        return $reached;
    }

    /**
     * The separate parts of the walkways that hold some nodes: each is every
     * node reached from the others of its part by the edges a way may use.
     *
     * @param  list<string>  $from  The node keys.
     * @param  bool  $stepFree  Whether to leave out every edge with steps.
     * @param  bool  $indoors  Whether the way may go through entrances.
     * @param  array<string, mixed>  $closed  The outdoor node keys of entrances the way may not use, as keys.
     * @return list<array<string, true>> The nodes of each part, as keys.
     */
    public function parts(array $from, bool $stepFree, bool $indoors, array $closed): array
    {
        $parts = [];
        $seen = [];
        foreach ($from as $start) {
            if (isset($seen[$start])) {
                continue;
            }
            $part = [$start => true];
            $queue = [$start];
            while ($queue !== []) {
                $node = array_pop($queue);
                foreach ($this->edges[$node] ?? [] as $edge) {
                    if (! isset($part[$edge['to']]) && Router::usable($node, $edge, $stepFree, $indoors, $closed)) {
                        $part[$edge['to']] = true;
                        $queue[] = $edge['to'];
                    }
                }
            }
            $seen += $part;
            $parts[] = $part;
        }

        return $parts;
    }

    /**
     * Where a place joins the walkways, of the nodes near it: the nearest one,
     * and the other end of the stretch from it that the place stands beside, so
     * the way need not walk back to go on. A stretch with steps is joined at
     * the nearest end only, so the way over them is always said. The other end
     * is left out when the straight way to it crosses steps, and a stretch the
     * nearest node is no end of is not joined, as steps may lie between.
     *
     * @param  float  $lat  The place's latitude.
     * @param  float  $lng  The place's longitude.
     * @param  non-empty-array<string, float>  $near  The distance in meters to each node near it, by the node's key.
     * @param  bool  $indoors  Whether the way may go through entrances.
     * @param  array<string, mixed>  $closed  The outdoor node keys of entrances the way may not use, as keys.
     * @return array<string, float> The nodes to join, a part of those given.
     */
    public function joins(float $lat, float $lng, array $near, bool $indoors, array $closed): array
    {
        asort($near);
        $nearest = array_key_first($near);
        $joins = [$nearest => $near[$nearest]];

        // Take the stretch the place stands closest to the side of, stairs too on a step-free
        // route: what lies past stairs beside the place is across them
        $least = $near[$nearest];
        foreach ($this->edges[$nearest] ?? [] as $edge) {
            if (isset($edge['kind']) || ! Router::usable($nearest, $edge, false, $indoors, $closed)) {
                continue;
            }
            $beside = Geo::beside($lat, $lng, $this->nodes[$nearest], $this->nodes[$edge['to']]);
            if ($beside !== null && $beside < $least) {
                $least = $beside;
                $joins = array_intersect_key($near, $edge['steps'] || $this->crossesSteps($lat, $lng, $edge['to']) ? [$nearest => true] : [$nearest => true, $edge['to'] => true]);
            }
        }

        return $joins;
    }

    /**
     * Whether the straight way from a place to a node crosses an outdoor
     * stretch with steps. Meeting one at the node itself does not count.
     *
     * @param  float  $lat  The place's latitude.
     * @param  float  $lng  The place's longitude.
     * @param  string  $node  The node's key.
     */
    public function crossesSteps(float $lat, float $lng, string $node): bool
    {
        foreach ($this->edges as $from => $edges) {
            foreach ($edges as $edge) {
                if ($edge['steps'] && ! isset($this->nodes[$from]['level']) && Geo::crosses($this->nodes[$node], ['lat' => $lat, 'lng' => $lng], $this->nodes[$from], $this->nodes[$edge['to']])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The outdoor points of the entrances.
     *
     * @return array<string, array{lat: float, lng: float}> The points, by node key.
     */
    public function entrances(): array
    {
        $points = [];
        foreach ($this->nodes as $key => $node) {
            if (! isset($node['level']) && array_any($this->edges[$key] ?? [], static fn (array $edge): bool => ($edge['kind'] ?? null) === PathGraphReader::ENTRANCE)) {
                $points[$key] = ['lat' => $node['lat'], 'lng' => $node['lng']];
            }
        }

        return $points;
    }
}
