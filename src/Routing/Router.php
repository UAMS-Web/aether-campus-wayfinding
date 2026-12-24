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
     * The shortest way from one node to another.
     *
     * @param  PathGraph  $graph  The walkways.
     * @param  string  $from  The start node's key.
     * @param  string  $to  The end node's key.
     * @param  bool  $stepFree  Whether to leave out every edge with steps.
     * @return array{nodes: list<string>, edges: list<Edge>}|null The nodes passed, in order, and the edges between them; null when no way connects them.
     */
    public function shortest(PathGraph $graph, string $from, string $to, bool $stepFree): ?array
    {
        // Start from the first node, with nothing walked
        /** @var array<string, float> $distance */
        $distance = [$from => 0.0];
        /** @var array<string, array{0: string, 1: Edge}> $previous */
        $previous = [];
        $done = [];
        /** @var SplPriorityQueue<float, string> $queue */
        $queue = new SplPriorityQueue;
        // cspell:words EXTR
        $queue->setExtractFlags(SplPriorityQueue::EXTR_DATA);
        $queue->insert($from, 0.0);

        // Settle the nearest unsettled node until the end is reached
        while (! $queue->isEmpty()) {
            $node = $queue->extract();
            if (! is_string($node) || isset($done[$node])) {
                continue;
            }
            $done[$node] = true;
            if ($node === $to) {
                break;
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

        // Give up when the end was never reached
        if (! isset($done[$to])) {
            return null;
        }

        // Walk back from the end to read the way in order
        $nodes = [$to];
        $edges = [];
        for ($node = $to; isset($previous[$node]); $node = $previous[$node][0]) {
            array_unshift($nodes, $previous[$node][0]);
            array_unshift($edges, $previous[$node][1]);
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }
}
