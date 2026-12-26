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
        ->toBe(['nodes' => [PathGraph::key(10.0, 20.0)], 'edges' => [], 'meters' => 3.5, 'wait' => 0.0]);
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

/**
 * A building's floors, each a corridor from a door at its west end to a room at
 * its east end, with a stair and an elevator side by side between them.
 *
 * @param  int  $floors  How many floors.
 * @param  list<string>  $kinds  The connectors the building has.
 */
function buildingOfFloors(int $floors, array $kinds = ['stairs', 'elevator']): PathGraph
{
    $at = ['stairs' => [10.0, 20.0002], 'elevator' => [10.0, 20.0001], 'escalator' => [10.0, 20.0002], 'ramp' => [10.0, 20.0002]];
    $features = [];
    foreach (range(1, $floors) as $level) {
        $features[] = walkway([[10.0, 20.0], [10.0, 20.0001], [10.0, 20.0002], [10.0, 20.001]], ['level' => $level]);
    }
    foreach ($kinds as $kind) {
        $features[] = connector($at[$kind], ['kind' => $kind, 'levels' => range(1, $floors)]);
    }

    return (new PathGraphReader)->read(writePathFile($features));
}

/**
 * The connectors the way from the first floor's door to a floor's room takes.
 *
 * @return list<string>|null Their kinds in order, or null when there is no way.
 */
function connectorsTaken(PathGraph $graph, int $floor, bool $stepFree): ?array
{
    $way = (new Router)->shortest($graph, [PathGraph::key(10.0, 20.0, 1) => 0.0], [PathGraph::key(10.0, 20.001, $floor) => 0.0], $stepFree);

    return $way === null ? null : array_values(array_filter(array_map(static fn (array $edge): ?string => $edge['kind'] ?? null, $way['edges'])));
}

it('takes the stairs beside an elevator, and the elevator when step-free', function (): void {
    $graph = buildingOfFloors(2);

    expect(connectorsTaken($graph, 2, false))->toBe(['stairs'])
        ->and(connectorsTaken($graph, 2, true))->toBe(['elevator']);
});

it('takes the elevator once the climb costs more than the wait', function (int $floor, string $kind): void {
    expect(connectorsTaken(buildingOfFloors(6), $floor, false))->toBe([$kind]);
})->with(['three levels up' => [4, 'stairs'], 'four levels up' => [5, 'elevator']]);

it('finds no step-free way between floors joined only by stairs or an escalator', function (string $kind): void {
    $graph = buildingOfFloors(2, [$kind]);

    expect(connectorsTaken($graph, 2, false))->toBe([$kind])
        ->and(connectorsTaken($graph, 2, true))->toBeNull();
})->with(['stairs', 'escalator']);

it('takes a ramp when the route must be step-free', function (): void {
    expect(connectorsTaken(buildingOfFloors(2, ['stairs', 'ramp']), 2, true))->toBe(['ramp']);
});

it("counts the distance walked apart from the connector's cost", function (string $kind, float $wait): void {
    $graph = buildingOfFloors(3, [$kind]);
    $from = PathGraph::key(10.0, 20.0, 3);
    $way = (new Router)->shortest($graph, [$from => 0.0], [PathGraph::key(10.0, 20.001, 1) => 0.0], false);

    expect($way['wait'] ?? null)->toBe($wait)
        ->and($way['meters'] ?? null)->toEqualWithDelta(Geo::meters(10.0, 20.0, 10.0, 20.001), 0.01);
})->with([['stairs', 30.0], ['escalator', 24.0], ['ramp', 80.0], ['elevator', 44.0]]);
