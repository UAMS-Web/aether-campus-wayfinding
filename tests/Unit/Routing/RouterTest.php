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
    $way = (new Router)->shortest(squareOfWalkways(), [PathGraph::key(10.0, 20.0) => 0.0], [PathGraph::key(10.001, 20.001) => 0.0], false);

    expect($way['nodes'] ?? null)->toBe([PathGraph::key(10.0, 20.0), PathGraph::key(10.001, 20.0), PathGraph::key(10.001, 20.001)])
        ->and(array_column($way['edges'] ?? [], 'name'))->toBe(['Short', 'Stairs']);
});

it('goes the long way round when the route must be step-free', function (): void {
    $way = (new Router)->shortest(squareOfWalkways(), [PathGraph::key(10.0, 20.0) => 0.0], [PathGraph::key(10.001, 20.001) => 0.0], true);

    expect(array_column($way['edges'] ?? [], 'steps'))->toBe([false, false, false, false])
        ->and($way['nodes'] ?? [])->toHaveCount(5);
});

it('finds no way to a point reached only by steps, when the route must be step-free', function (): void {
    $graph = squareOfWalkways();

    expect((new Router)->shortest($graph, [PathGraph::key(10.0, 20.0) => 0.0], [PathGraph::key(10.002, 20.001) => 0.0], true))->toBeNull()
        ->and((new Router)->shortest($graph, [PathGraph::key(10.0, 20.0) => 0.0], [PathGraph::key(10.002, 20.001) => 0.0], false))->not->toBeNull();
});

it('walks nowhere from a node to itself', function (): void {
    expect((new Router)->shortest(squareOfWalkways(), [PathGraph::key(10.0, 20.0) => 1.5], [PathGraph::key(10.0, 20.0) => 2.0], true))
        ->toBe(['nodes' => [PathGraph::key(10.0, 20.0)], 'edges' => [], 'meters' => 3.5]);
});

it('finds the nodes within a distance, skipping nodes only steps leave on a step-free route', function (): void {
    $graph = squareOfWalkways();

    expect(array_keys($graph->near(10.0021, 20.001, 50.0, false)))->toBe([PathGraph::key(10.002, 20.001)])
        ->and(array_keys($graph->near(10.0021, 20.001, 150.0, true)))->toBe([PathGraph::key(10.001, 20.001)])
        ->and($graph->near(10.0021, 20.001, 5.0, false))->toBe([]);
});

it('starts from whichever nearby node gives the shortest whole way, not just the nearest', function (): void {
    // A dead-end stub is nearest the start; only the farther node reaches the end without steps
    $graph = (new PathGraphReader)->read(writePathFile([
        walkway([[10.0, 20.0], [10.0, 20.001]], ['name' => 'Stub']),
        walkway([[10.0, 20.001], [10.0, 20.002]], ['name' => 'Stairs', 'steps' => true]),
        walkway([[10.0003, 20.0], [10.0, 20.002]], ['name' => 'Ramp']),
    ]));
    $starts = $graph->near(10.0, 19.9999, 75.0, true);
    $ends = $graph->near(10.0, 20.002, 75.0, true);

    $way = (new Router)->shortest($graph, $starts, $ends, true);

    expect($starts)->toHaveKeys([PathGraph::key(10.0, 20.0), PathGraph::key(10.0003, 20.0)])
        ->and($way['nodes'] ?? null)->toBe([PathGraph::key(10.0003, 20.0), PathGraph::key(10.0, 20.002)])
        ->and($way['meters'] ?? null)->toEqualWithDelta($starts[PathGraph::key(10.0003, 20.0)] + $graph->edges[PathGraph::key(10.0003, 20.0)][0]['meters'], 0.001);
});

it('takes the step-free one of two walkways between the same points on a step-free route', function (): void {
    $graph = (new PathGraphReader)->read(writePathFile([
        walkway([[10.0, 20.0], [10.001, 20.0]], ['name' => 'Stairs', 'steps' => true]),
        walkway([[10.0, 20.0], [10.001, 20.0]], ['name' => 'Ramp']),
    ]));

    $way = (new Router)->shortest($graph, [PathGraph::key(10.0, 20.0) => 0.0], [PathGraph::key(10.001, 20.0) => 0.0], true);

    expect(array_column($way['edges'] ?? [], 'name'))->toBe(['Ramp']);
});
