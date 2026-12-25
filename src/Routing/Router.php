<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

use SplPriorityQueue;

/**
 * Finds the shortest way between two nodes of a path graph, by Dijkstra's
 * algorithm over the edges' lengths.
 *
 * @phpstan-import-type Edge from PathGraph
 */
final class Router
{
    /**
     * The shortest way from any of several start nodes to any of several end
     * nodes, counting the walk to the start node and from the end node.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  array<string, float>  $starts  The meters to walk to each start node, by its key.
     * @param  array<string, float>  $ends  The meters to walk from each end node, by its key.
     * @param  bool  $stepFree  Whether to leave out every edge with steps.
     * @return array{nodes: list<string>, edges: list<Edge>, meters: float}|null The nodes passed, in order, the edges between them and the whole distance; null when no way connects them.
     */
    public function shortest(PathGraph $graph, array $starts, array $ends, bool $stepFree): ?array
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
                if ($stepFree && $edge['steps']) {
                    continue;
                }
                $walked = $distance[$node] + $edge['meters'];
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

        return ['nodes' => $nodes, 'edges' => $edges, 'meters' => $best];
    }
}
