<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

use SplPriorityQueue;

/**
 * Finds the shortest way between two nodes of a path graph, by Dijkstra's
 * algorithm over the edges' lengths. A connector between levels has no length,
 * so it costs what its climb and any wait are worth in meters of walking: a
 * route takes the stairs beside an elevator for a few levels, and the elevator
 * for more.
 *
 * @phpstan-import-type Edge from PathGraph
 */
final class Router
{
    /**
     * What each kind of connector costs, in meters of walking: once for the
     * ride, such as the wait for an elevator, and again for each level passed.
     *
     * @var array<string, array{once: float, level: float}>
     */
    private const array CONNECTORS = [
        'stairs' => ['once' => 0.0, 'level' => 15.0],
        'escalator' => ['once' => 0.0, 'level' => 12.0],
        'ramp' => ['once' => 0.0, 'level' => 40.0],
        'elevator' => ['once' => 40.0, 'level' => 2.0],
    ];

    /**
     * The shortest way from any of several start nodes to any of several end
     * nodes, counting the walk to the start node and from the end node.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  array<string, float>  $starts  The meters to walk to each start node, by its key.
     * @param  array<string, float>  $ends  The meters to walk from each end node, by its key.
     * @param  bool  $stepFree  Whether to leave out every edge with steps.
     * @param  bool  $indoors  Whether the way may go through entrances; a way between two outdoor places never cuts through a building.
     * @param  array<string, mixed>  $closed  The outdoor node keys of entrances the way may not use, as keys.
     * @return array{nodes: list<string>, edges: list<Edge>, meters: float, wait: float}|null The nodes passed, in order, the edges between them, the distance walked, and the cost of the connectors taken in meters of walking; null when no way connects them.
     */
    public function shortest(PathGraph $graph, array $starts, array $ends, bool $stepFree, bool $indoors = true, array $closed = []): ?array
    {
        // Start from every start node at once, each at the walk to it
        /** @var array<string, float> $distance */
        $distance = [];
        /** @var array<string, array{0: string, 1: Edge}> $previous */
        $previous = [];
        $done = [];
        // cspell:words EXTR
        /** @var SplPriorityQueue<float, string> $queue */
        $queue = new SplPriorityQueue;
        $queue->setExtractFlags(SplPriorityQueue::EXTR_DATA);
        foreach ($starts as $key => $meters) {
            $distance[$key] = $meters;
            $queue->insert($key, -$meters);
        }

        // Settle the nearest unsettled node until no shorter way to an end can remain
        $best = INF;
        $end = null;
        while (! $queue->isEmpty()) {
            $node = $queue->extract();
            if (! is_string($node) || isset($done[$node])) {
                continue;
            }
            if ($distance[$node] >= $best) {
                break;
            }
            $done[$node] = true;

            // Keep the best way to an end so far
            if (isset($ends[$node]) && $best > $distance[$node] + $ends[$node]) {
                $best = $distance[$node] + $ends[$node];
                $end = $node;
            }

            // Shorten the way to each neighbor this node reaches
            foreach ($graph->edges[$node] ?? [] as $edge) {
                if (! self::usable($node, $edge, $stepFree, $indoors, $closed)) {
                    continue;
                }
                $walked = $distance[$node] + $edge['meters'] + self::connectorCost($graph, $node, $edge);
                if (! isset($distance[$edge['to']]) || $walked < $distance[$edge['to']]) {
                    $distance[$edge['to']] = $walked;
                    $previous[$edge['to']] = [$node, $edge];
                    $queue->insert($edge['to'], -$walked);
                }
            }
        }

        // Give up when no end was reached
        if ($end === null) {
            return null;
        }

        // Walk back from the end to read the way in order
        $nodes = [$end];
        $edges = [];
        for ($node = $end; isset($previous[$node]); $node = $previous[$node][0]) {
            array_unshift($nodes, $previous[$node][0]);
            array_unshift($edges, $previous[$node][1]);
        }

        // Report the distance walked apart from what the connectors cost
        $wait = 0.0;
        foreach ($edges as $index => $edge) {
            $wait += self::connectorCost($graph, $nodes[$index], $edge);
        }

        return ['nodes' => $nodes, 'edges' => $edges, 'meters' => $best - $wait, 'wait' => $wait];
    }

    /**
     * Whether a way may use an edge.
     *
     * @param  string  $from  The node the edge leaves.
     * @param  Edge  $edge  The edge.
     * @param  bool  $stepFree  Whether to leave out every edge with steps.
     * @param  bool  $indoors  Whether the way may go through entrances.
     * @param  array<string, mixed>  $closed  The outdoor node keys of entrances the way may not use, as keys.
     */
    public static function usable(string $from, array $edge, bool $stepFree, bool $indoors, array $closed): bool
    {
        if ($stepFree && $edge['steps']) {
            return false;
        }

        return ($edge['kind'] ?? null) !== PathGraphReader::ENTRANCE || ($indoors && ! isset($closed[$from]) && ! isset($closed[$edge['to']]));
    }

    /**
     * What an edge costs beyond its length: nothing for a walkway.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  string  $from  The node the edge leaves.
     * @param  Edge  $edge  The edge.
     * @return float The cost, in meters of walking.
     */
    private static function connectorCost(PathGraph $graph, string $from, array $edge): float
    {
        $cost = self::CONNECTORS[$edge['kind'] ?? ''] ?? null;
        if ($cost === null) {
            return 0.0;
        }
        $levels = abs(($graph->nodes[$edge['to']]['level'] ?? 0) - ($graph->nodes[$from]['level'] ?? 0));

        return $cost['once'] + $cost['level'] * $levels;
    }
}
