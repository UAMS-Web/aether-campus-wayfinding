<?php

declare(strict_types=1);

use UAMSWeb\Aether\CampusWayfinding\Routing\InvalidPathData;
use UAMSWeb\Aether\CampusWayfinding\Routing\PathGraph;
use UAMSWeb\Aether\CampusWayfinding\Routing\PathGraphReader;

it('joins walkways that share a point, with an edge each way', function (): void {
    $graph = (new PathGraphReader)->read(writePathFile([
        walkway([[10.0, 20.0], [10.001, 20.0]], ['name' => 'North Walk', 'surface' => 'Brick', 'slope' => 'gentle']),
        walkway([[10.001, 20.0], [10.001, 20.001]], ['steps' => true]),
    ]));

    $corner = PathGraph::key(10.001, 20.0);
    expect($graph->nodes)->toHaveCount(3)
        ->and($graph->edges[$corner])->toHaveCount(2)
        ->and($graph->edges[PathGraph::key(10.0, 20.0)])->toBe([['to' => $corner, 'meters' => $graph->edges[$corner][0]['meters'], 'steps' => false, 'name' => 'North Walk', 'surface' => 'Brick', 'slope' => 'gentle']])
        ->and($graph->edges[$corner][0]['meters'])->toEqualWithDelta(111.2, 0.1)
        ->and($graph->edges[$corner][1])->toMatchArray(['to' => PathGraph::key(10.001, 20.001), 'steps' => true, 'name' => null, 'surface' => null, 'slope' => null]);
});

it('reads each line of a MultiLineString and leaves a closed walkway out', function (): void {
    $graph = (new PathGraphReader)->read(writePathFile([
        ['type' => 'Feature', 'properties' => null, 'geometry' => ['type' => 'MultiLineString', 'coordinates' => [[[20.0, 10.0], [20.0, 10.001]], [[20.1, 10.1], [20.1, 10.101]]]]],
        walkway([[11.0, 21.0], [11.001, 21.0]], ['closed' => true]),
    ]));

    expect($graph->nodes)->toHaveCount(4)->not->toHaveKey(PathGraph::key(11.0, 21.0))
        // One edge at each end, so no way joins the end of one line to the start of the next
        ->and(array_map(count(...), array_values($graph->edges)))->toBe([1, 1, 1, 1]);
});

it('skips a stretch whose two ends are one point', function (): void {
    $graph = (new PathGraphReader)->read(writePathFile([walkway([[10.0, 20.0], [10.0, 20.0], [10.001, 20.0]])]));

    expect($graph->nodes)->toHaveCount(2)
        ->and($graph->edges[PathGraph::key(10.0, 20.0)])->toHaveCount(1);
});

it('refuses a path file it cannot use, naming the fault', function (mixed $contents, string $message): void {
    $path = writePathFile($contents);

    expect(fn (): PathGraph => (new PathGraphReader)->read($path))->toThrow(InvalidPathData::class, $message);
})->with([
    'not JSON' => ['{', 'is not valid JSON'],
    'not a FeatureCollection' => ['{"type":"Feature"}', 'is not a GeoJSON FeatureCollection'],
    'a feature without a geometry' => [[['type' => 'Feature', 'properties' => []]], 'feature 0 of the path file'],
    'a point' => [[['type' => 'Feature', 'properties' => [], 'geometry' => ['type' => 'Point', 'coordinates' => [20.0, 10.0]]]], 'is not a LineString or a MultiLineString'],
    'steps that are not true or false' => [[walkway([[10.0, 20.0], [10.001, 20.0]], ['steps' => 'yes'])], 'has a "steps" property that is not true or false'],
    'closed that is not true or false' => [[walkway([[10.0, 20.0], [10.001, 20.0]], ['closed' => 1])], 'has a "closed" property that is not true or false'],
    'a name that is not text' => [[walkway([[10.0, 20.0], [10.001, 20.0]], ['name' => 5])], 'has a "name" property that is not text'],
    'a slope that is not text' => [[walkway([[10.0, 20.0], [10.001, 20.0]], ['slope' => 0.05])], 'has a "slope" property that is not text'],
    'properties that are not an object' => [[['type' => 'Feature', 'properties' => 'x', 'geometry' => ['type' => 'LineString', 'coordinates' => [[20.0, 10.0], [20.0, 10.001]]]]], 'has properties that are not an object'],
    'a line of one point' => [[walkway([[10.0, 20.0]])], 'has a line with fewer than two points'],
    'a latitude out of range' => [[walkway([[95.0, 20.0], [10.0, 20.0]])], 'has a point that is not a longitude and latitude in range'],
    'a longitude out of range' => [[walkway([[10.0, 190.0], [10.0, 20.0]])], 'has a point that is not a longitude and latitude in range'],
    'a point that is not a number' => [[['type' => 'Feature', 'properties' => [], 'geometry' => ['type' => 'LineString', 'coordinates' => [['a', 10.0], [20.0, 10.0]]]]], 'has a point that is not'],
    'the second feature' => [[walkway([[10.0, 20.0], [10.001, 20.0]]), walkway([[10.0, 20.0]])], 'feature 1 of the path file'],
]);

it('refuses a path file that does not exist', function (): void {
    expect(fn (): PathGraph => (new PathGraphReader)->read(sys_get_temp_dir().DIRECTORY_SEPARATOR.'missing-'.uniqid().'.geojson'))
        ->toThrow(InvalidPathData::class, 'cannot be read');
});

it('joins two floors only at the connector', function (): void {
    $corridor = [[10.0, 20.0], [10.001, 20.0]];
    $graph = (new PathGraphReader)->read(writePathFile([
        walkway($corridor, ['level' => 1]),
        walkway($corridor, ['level' => 2]),
        connector([10.001, 20.0], ['kind' => 'elevator', 'levels' => [1, 2], 'name' => 'North lift']),
    ]));

    $first = PathGraph::key(10.001, 20.0, 1);
    $second = PathGraph::key(10.001, 20.0, 2);
    $across = [];
    foreach ($graph->edges as $from => $edges) {
        foreach ($edges as $edge) {
            if (($graph->nodes[$from]['level'] ?? null) !== ($graph->nodes[$edge['to']]['level'] ?? null)) {
                $across[] = [$from, $edge['to']];
            }
        }
    }

    expect($graph->nodes)->toHaveCount(4)
        ->and($across)->toEqualCanonicalizing([[$first, $second], [$second, $first]])
        ->and($graph->edges[$first][1])->toBe(['to' => $second, 'meters' => 0.0, 'steps' => false, 'name' => 'North lift', 'surface' => null, 'slope' => null, 'kind' => 'elevator']);
});

it('keeps a floor apart from the walkway outside under the same points', function (): void {
    $graph = (new PathGraphReader)->read(writePathFile([
        walkway([[10.0, 20.0], [10.001, 20.0]]),
        walkway([[10.0, 20.0], [10.001, 20.0]], ['level' => 0]),
    ]));

    expect($graph->nodes)->toHaveCount(4)
        ->and($graph->nodes[PathGraph::key(10.0, 20.0)])->toBe(['lat' => 10.0, 'lng' => 20.0])
        ->and(array_keys($graph->near(10.0, 20.0, 1.0, false)))->toBe([PathGraph::key(10.0, 20.0)]);
});

it('counts a connector as steps by its kind', function (string $kind, bool $steps): void {
    $graph = (new PathGraphReader)->read(writePathFile([connector([10.0, 20.0], ['kind' => $kind, 'levels' => [1, 2, 3]])]));

    $edges = $graph->edges[PathGraph::key(10.0, 20.0, 1)];

    expect($edges)->toHaveCount(2)
        ->and(array_unique(array_column($edges, 'steps')))->toBe([$steps]);
})->with([['stairs', true], ['escalator', true], ['elevator', false], ['ramp', false]]);

it('leaves a closed connector out', function (): void {
    $graph = (new PathGraphReader)->read(writePathFile([connector([10.0, 20.0], ['kind' => 'elevator', 'levels' => [1, 2], 'closed' => true])]));

    expect($graph->nodes)->toBe([])->and($graph->edges)->toBe([]);
});

it('refuses an invalid level or connector, naming the feature', function (array $feature, string $message): void {
    $path = writePathFile([walkway([[10.0, 20.0], [10.001, 20.0]]), $feature]);

    expect(fn (): PathGraph => (new PathGraphReader)->read($path))
        ->toThrow(InvalidPathData::class, "feature 1 of the path file {$path} {$message}");
})->with([
    'a level that is text' => [walkway([[10.0, 20.0], [10.001, 20.0]], ['level' => '2']), 'has a "level" property that is not a whole number'],
    'a level with a fraction' => [walkway([[10.0, 20.0], [10.001, 20.0]], ['level' => 1.5]), 'has a "level" property that is not a whole number'],
    'an unknown kind' => [connector([10.0, 20.0], ['kind' => 'lift', 'levels' => [1, 2]]), 'is a connector whose "kind" is not one of stairs, elevator, escalator, ramp, entrance'],
    'no kind' => [connector([10.0, 20.0], ['levels' => [1, 2]]), 'is a connector whose "kind" is not one of'],
    'no levels' => [connector([10.0, 20.0], ['kind' => 'stairs']), 'is a connector whose "levels" is not a list'],
    'one level' => [connector([10.0, 20.0], ['kind' => 'stairs', 'levels' => [1]]), 'is a connector whose "levels" is not a list'],
    'a repeated level' => [connector([10.0, 20.0], ['kind' => 'stairs', 'levels' => [1, 2, 2]]), 'is a connector whose "levels" is not a list'],
    'a level that is not a number' => [connector([10.0, 20.0], ['kind' => 'stairs', 'levels' => [1, '2']]), 'is a connector whose "levels" is not a list'],
    'a point out of range' => [connector([95.0, 20.0], ['kind' => 'stairs', 'levels' => [1, 2]]), 'has a point that is not a longitude and latitude in range'],
]);

it('joins the outdoor point of an entrance to its level', function (): void {
    $graph = (new PathGraphReader)->read(writePathFile([
        walkway([[10.0, 20.0], [10.001, 20.0]]),
        walkway([[10.001, 20.0], [10.002, 20.0]], ['level' => 1]),
        connector([10.001, 20.0], ['kind' => 'entrance', 'level' => 1, 'steps' => true, 'name' => 'North door']),
    ]));

    $outside = PathGraph::key(10.001, 20.0);
    $inside = PathGraph::key(10.001, 20.0, 1);

    expect($graph->edges[$outside][1])->toBe(['to' => $inside, 'meters' => 0.0, 'steps' => true, 'name' => 'North door', 'surface' => null, 'slope' => null, 'kind' => 'entrance'])
        ->and(array_keys($graph->entrances()))->toBe([$outside]);
});

it('refuses an entrance without a level', function (): void {
    $path = writePathFile([connector([10.0, 20.0], ['kind' => 'entrance'])]);

    expect(fn (): PathGraph => (new PathGraphReader)->read($path))
        ->toThrow(InvalidPathData::class, "feature 0 of the path file {$path} is an entrance without a \"level\"");
});

it('keeps what closed features would add apart from the walkways', function (): void {
    $graph = (new PathGraphReader)->read(writePathFile([
        walkway([[10.0, 20.0], [10.001, 20.0]]),
        walkway([[10.001, 20.0], [10.002, 20.0]], ['name' => 'Shut', 'closed' => true]),
        walkway([[10.0, 20.0]], ['closed' => true]),
    ]));
    $open = $graph->withClosed();

    expect(array_keys($graph->nodes))->toHaveCount(2)
        ->and($open?->nodes)->toHaveCount(3)
        ->and(array_column($open->edges[PathGraph::key(10.001, 20.0)] ?? [], 'closed'))->toBe([1])
        ->and(array_column($graph->edges[PathGraph::key(10.001, 20.0)] ?? [], 'closed'))->toBe([])
        ->and($graph->closedFaults)->toHaveCount(1)
        ->and($graph->closedFaults[0])->toContain('feature 2');
});

it('has no graph with closures when nothing is closed', function (): void {
    expect((new PathGraphReader)->read(writePathFile([walkway([[10.0, 20.0], [10.001, 20.0]])]))->withClosed())->toBeNull();
});
