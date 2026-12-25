<?php

declare(strict_types=1);

use UAMSWeb\Aether\CampusWayfinding\FloorPlans\InvalidPlanData;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\PlanDrawing;

/**
 * A floor plan's GeoJSON is read into shapes on a flat drawing, north up, a
 * meter east as long as a meter north, and anything it cannot draw is an
 * error that names the feature.
 *
 * @command  vendor/bin/pest tests/Unit/FloorPlans/PlanDrawingTest.php
 */

/**
 * A FeatureCollection of the given geometries, as JSON.
 *
 * @param  list<array<string, mixed>>  $geometries  The geometries, each as a feature's `geometry`.
 * @param  array<string, mixed>  $properties  The properties every feature carries.
 */
function planJson(array $geometries, array $properties = []): string
{
    $features = array_map(fn (array $geometry): array => ['type' => 'Feature', 'properties' => $properties, 'geometry' => $geometry], $geometries);

    return json_encode(['type' => 'FeatureCollection', 'features' => $features], JSON_THROW_ON_ERROR);
}

it('draws a square at the equator as a square, north up', function (): void {
    $drawing = PlanDrawing::fromGeoJson(planJson([
        ['type' => 'Polygon', 'coordinates' => [[[0, 0], [0.001, 0], [0.001, 0.001], [0, 0.001], [0, 0]]]],
    ], ['name' => '  Lobby  ']));

    expect($drawing->viewBox())->toBe('0 0 1000 1000')
        ->and($drawing->shapes)->toBe([['kind' => 'area', 'name' => 'Lobby', 'd' => 'M0 1000 L1000 1000 L1000 0 L0 0 L0 1000 Z']])
        ->and($drawing->bounds)->toBe(['west' => 0.0, 'south' => 0.0, 'east' => 0.001, 'north' => 0.001]);
});

it('stretches north and south by the latitude, so a meter is as long either way', function (): void {
    $drawing = PlanDrawing::fromGeoJson(planJson([['type' => 'LineString', 'coordinates' => [[0, 59.999], [0.002, 60.001]]]]));

    // A degree of longitude at 60 degrees north is half a degree of latitude
    expect($drawing->viewBox())->toBe('0 0 1000 2000')
        ->and($drawing->shapes[0])->toBe(['kind' => 'line', 'name' => null, 'd' => 'M0 2000 L1000 0']);
});

it('draws every part of a multi-part feature, and leaves points out', function (): void {
    $drawing = PlanDrawing::fromGeoJson(planJson([
        ['type' => 'MultiPolygon', 'coordinates' => [
            [[[0, 0], [0.0005, 0], [0.0005, 0.0005], [0, 0]]],
            [[[0.0005, 0.0005], [0.001, 0.0005], [0.001, 0.001], [0.0005, 0.0005]]],
        ]],
        ['type' => 'MultiLineString', 'coordinates' => [[[0, 0.001], [0.001, 0.001]], [[0, 0], [0.001, 0]]]],
        ['type' => 'Point', 'coordinates' => [5, 5]],
        ['type' => 'MultiPoint', 'coordinates' => [[5, 5]]],
    ]));

    expect(array_column($drawing->shapes, 'd'))->toBe([
        'M0 1000 L500 1000 L500 500 L0 1000 Z M500 500 L1000 500 L1000 0 L500 500 Z',
        'M0 0 L1000 0 M0 1000 L1000 1000',
    ])->and(array_column($drawing->shapes, 'kind'))->toBe(['area', 'line']);
});

it('places a point inside the plan, and none outside it', function (): void {
    $drawing = PlanDrawing::fromGeoJson(planJson([['type' => 'LineString', 'coordinates' => [[0, 0], [0.001, 0.001]]]]));

    // Round away the cosine of a latitude a hair north of the equator
    $at = fn (float $lat, float $lng): ?array => array_map(fn (float $value): float => round($value, 3), $drawing->locate($lat, $lng) ?? []);

    expect($at(0.00025, 0.00075))->toBe(['x' => 750.0, 'y' => 750.0])
        ->and($at(0.001, 0.0))->toBe(['x' => 0.0, 'y' => 0.0])
        ->and($drawing->locate(0.0011, 0.0005))->toBeNull()
        ->and($drawing->locate(-0.0001, 0.0005))->toBeNull()
        ->and($drawing->locate(0.0005, 0.0011))->toBeNull()
        ->and($drawing->locate(0.0005, -0.0001))->toBeNull();
});

it('refuses a plan it cannot draw, naming the fault', function (string $json, string $message): void {
    expect(fn (): PlanDrawing => PlanDrawing::fromGeoJson($json))->toThrow(InvalidPlanData::class, $message);
})->with([
    'not JSON' => ['{', 'The plan file is not valid JSON: Syntax error.'],
    'not a FeatureCollection' => ['{"type":"Feature"}', 'The plan file is not a GeoJSON FeatureCollection.'],
    'features not a list' => ['{"type":"FeatureCollection","features":{"a":1}}', 'The plan file is not a GeoJSON FeatureCollection.'],
    'nothing drawn' => [planJson([['type' => 'Point', 'coordinates' => [0, 0]]]), 'The plan file has no Polygon or LineString feature to draw.'],
    'a feature with no geometry' => ['{"type":"FeatureCollection","features":[{"type":"Feature","geometry":null}]}', 'Feature 0 of the plan file is not a GeoJSON Feature with a geometry.'],
    'a geometry it does not draw' => [planJson([['type' => 'GeometryCollection', 'coordinates' => []]]), 'Feature 0 of the plan file is a GeometryCollection, which a plan does not draw.'],
    'a name that is not text' => [planJson([['type' => 'LineString', 'coordinates' => [[0, 0], [1, 1]]]], ['name' => 3]), 'Feature 0 of the plan file has a name that is not text.'],
    'a line of one point' => [planJson([['type' => 'LineString', 'coordinates' => [[0, 0]]]]), 'Feature 0 of the plan file has a line or ring with fewer than two points.'],
    'a position in text' => [planJson([['type' => 'LineString', 'coordinates' => [[0, 0], ['1', 1]]]]), 'Feature 0 of the plan file has a position that is not a longitude and latitude.'],
    'a latitude past the pole' => [planJson([['type' => 'LineString', 'coordinates' => [[0, 0], [1, 91]]]]), 'Feature 0 of the plan file has a position that is not a longitude and latitude.'],
    'a longitude past the antimeridian' => [planJson([['type' => 'LineString', 'coordinates' => [[0, 0], [181, 1]]]]), 'Feature 0 of the plan file has a position that is not a longitude and latitude.'],
    'a polygon in a multi-polygon that is not a list' => [planJson([['type' => 'MultiPolygon', 'coordinates' => [5]]]), 'Feature 0 of the plan file has a line or ring with fewer than two points.'],
    'a plan with no width' => [planJson([['type' => 'LineString', 'coordinates' => [[0, 0], [0, 1]]]]), 'The plan file has no extent: every point lies on one line.'],
    'a plan with no height' => [planJson([['type' => 'LineString', 'coordinates' => [[0, 0], [1, 0]]]]), 'The plan file has no extent: every point lies on one line.'],
    'a polygon with no rings' => [planJson([['type' => 'Polygon', 'coordinates' => []]]), 'Feature 0 of the plan file has no rings or lines to draw.'],
    'a multi-polygon with no polygons' => [planJson([['type' => 'MultiPolygon', 'coordinates' => []]]), 'Feature 0 of the plan file has no rings or lines to draw.'],
    'a multi-line with no lines' => [planJson([['type' => 'MultiLineString', 'coordinates' => []]]), 'Feature 0 of the plan file has no rings or lines to draw.'],
    'a later feature at fault' => [planJson([['type' => 'LineString', 'coordinates' => [[0, 0], [1, 1]]], ['type' => 'Circle', 'coordinates' => []]]), 'Feature 1 of the plan file is a Circle'],
]);

it('refuses a plan file larger than it reads on a page request', function (): void {
    $json = planJson([['type' => 'LineString', 'coordinates' => [[0, 0], [1, 1]]]]);

    expect(fn (): PlanDrawing => PlanDrawing::fromGeoJson(str_pad($json, PlanDrawing::MAX_BYTES + 1)))
        ->toThrow(InvalidPlanData::class, 'The plan file is larger than 5000000 bytes.')
        ->and(PlanDrawing::fromGeoJson(str_pad($json, PlanDrawing::MAX_BYTES))->shapes)->toHaveCount(1);
});

it('keeps a drawing whole through the cache, and refuses another format', function (): void {
    $drawing = PlanDrawing::fromGeoJson(planJson([['type' => 'LineString', 'coordinates' => [[0, 0], [0.001, 0.001]]]], ['name' => 'Hall']));
    $stored = $drawing->toCache();

    expect(PlanDrawing::fromCache($stored))->toEqual($drawing)
        ->and(PlanDrawing::fromCache(['format' => PlanDrawing::FORMAT + 1] + $stored))->toBeNull()
        ->and(PlanDrawing::fromCache(array_merge($stored, ['height' => 1])))->toBeNull()
        ->and(PlanDrawing::fromCache(array_merge($stored, ['shapes' => 'x'])))->toBeNull()
        ->and(PlanDrawing::fromCache(array_merge($stored, ['bounds' => null])))->toBeNull()
        ->and(PlanDrawing::fromCache(null))->toBeNull();
});
