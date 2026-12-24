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

    expect($graph->nodes)->toHaveCount(4)->not->toHaveKey(PathGraph::key(11.0, 21.0));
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
