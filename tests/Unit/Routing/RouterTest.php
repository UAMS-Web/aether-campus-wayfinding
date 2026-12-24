<?php

declare(strict_types=1);

use UAMSWeb\Aether\CampusWayfinding\Routing\Geo;
use UAMSWeb\Aether\CampusWayfinding\Routing\PathGraph;
use UAMSWeb\Aether\CampusWayfinding\Routing\PathGraphReader;
use UAMSWeb\Aether\CampusWayfinding\Routing\Router;

/**
 * A square of walkways: a short way from A to C over steps through B, and a
 * longer step-free way through D and E, with F reached only by steps.
 */
function squareOfWalkways(): PathGraph
{
    return (new PathGraphReader)->read(writePathFile([
        walkway([[10.0, 20.0], [10.001, 20.0]], ['name' => 'Short']),
        walkway([[10.001, 20.0], [10.001, 20.001]], ['name' => 'Stairs', 'steps' => true]),
        walkway([[10.0, 20.0], [9.999, 20.0], [9.999, 20.002], [10.001, 20.002], [10.001, 20.001]], ['name' => 'Long']),
        walkway([[10.001, 20.001], [10.002, 20.001]], ['steps' => true]),
    ]));
}

it('measures the distance between two points on the ground', function (): void {
    expect(Geo::meters(0.0, 0.0, 1.0, 0.0))->toEqualWithDelta(111_195.1, 0.5)
        ->and(Geo::meters(10.0, 20.0, 10.0, 20.0))->toBe(0.0);
});

it('takes the shortest way, over steps when they are allowed', function (): void {
    $way = (new Router)->shortest(squareOfWalkways(), PathGraph::key(10.0, 20.0), PathGraph::key(10.001, 20.001), false);

    expect($way['nodes'] ?? null)->toBe([PathGraph::key(10.0, 20.0), PathGraph::key(10.001, 20.0), PathGraph::key(10.001, 20.001)])
        ->and(array_column($way['edges'] ?? [], 'name'))->toBe(['Short', 'Stairs']);
});

it('goes the long way round when the route must be step-free', function (): void {
    $way = (new Router)->shortest(squareOfWalkways(), PathGraph::key(10.0, 20.0), PathGraph::key(10.001, 20.001), true);

    expect(array_column($way['edges'] ?? [], 'steps'))->toBe([false, false, false, false])
        ->and($way['nodes'] ?? [])->toHaveCount(5);
});

it('finds no way to a point reached only by steps, when the route must be step-free', function (): void {
    $graph = squareOfWalkways();

    expect((new Router)->shortest($graph, PathGraph::key(10.0, 20.0), PathGraph::key(10.002, 20.001), true))->toBeNull()
        ->and((new Router)->shortest($graph, PathGraph::key(10.0, 20.0), PathGraph::key(10.002, 20.001), false))->not->toBeNull();
});

it('walks nowhere from a node to itself', function (): void {
    expect((new Router)->shortest(squareOfWalkways(), PathGraph::key(10.0, 20.0), PathGraph::key(10.0, 20.0), true))
        ->toBe(['nodes' => [PathGraph::key(10.0, 20.0)], 'edges' => []]);
});

it('finds the nearest node within a distance, skipping nodes only steps leave on a step-free route', function (): void {
    $graph = squareOfWalkways();

    expect($graph->nearest(10.0021, 20.001, 50.0, false)['key'] ?? null)->toBe(PathGraph::key(10.002, 20.001))
        ->and($graph->nearest(10.0021, 20.001, 150.0, true)['key'] ?? null)->toBe(PathGraph::key(10.001, 20.001))
        ->and($graph->nearest(10.0021, 20.001, 5.0, false))->toBeNull();
});
