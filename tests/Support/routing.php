<?php

declare(strict_types=1);

use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use UAMSWeb\Aether\CampusWayfinding\Tests\Support\TemporaryPaths;
use UAMSWeb\Aether\CampusWayfinding\Tests\TestCase;

/*
 * Walkway files for the routing tests, and the campus they route over. Each
 * file is written to its own name in the system's temporary directory, so
 * parallel workers never share one.
 *
 * The seeded campus joins Central Building (building-1), the pharmacy and
 * Cafe 10 by walkways where the short way from the pharmacy to the cafe has
 * steps and a longer ramp avoids them, and the Bell Tower is reached only by
 * steps. Central Building has a main door with steps and a step-free east
 * door; the Annex has only a main door with steps.
 *
 * `requestRoute()` asks the endpoint for a route and `instructions()` reads its steps.
 */

/**
 * One walkway, as a GeoJSON LineString feature.
 *
 * @param  list<array{0: float, 1: float}>  $points  The points, each as a latitude and a longitude.
 * @param  array<string, mixed>  $properties  The walkway's properties.
 * @return array<string, mixed> The feature.
 */
function walkway(array $points, array $properties = []): array
{
    return [
        'type' => 'Feature',
        'properties' => $properties,
        'geometry' => ['type' => 'LineString', 'coordinates' => array_map(static fn (array $point): array => [$point[1], $point[0]], $points)],
    ];
}

/**
 * A connector between levels as a GeoJSON feature.
 *
 * @param  array{0: float, 1: float}  $point  Its latitude and longitude.
 * @param  array<string, mixed>  $properties  Its properties.
 * @return array<string, mixed> The feature.
 */
function connector(array $point, array $properties): array
{
    return [
        'type' => 'Feature',
        'properties' => $properties,
        'geometry' => ['type' => 'Point', 'coordinates' => [$point[1], $point[0]]],
    ];
}

/**
 * Write a path file, returning its path.
 *
 * @param  mixed  $contents  The file's contents: a list of features for a FeatureCollection, or a string to write as it is.
 * @return string The file's path.
 */
function writePathFile(mixed $contents): string
{
    $path = TemporaryPaths::make('aether-campus-wayfinding-paths', '.geojson');
    $json = is_string($contents) ? $contents : json_encode(['type' => 'FeatureCollection', 'features' => $contents], JSON_THROW_ON_ERROR);
    file_put_contents($path, $json);

    return $path;
}

/**
 * The walkways of the seeded campus.
 *
 * @return list<array<string, mixed>> The features.
 */
function campusWalkways(): array
{
    return [
        walkway([[10.0501, -20.0201], [10.051, -20.021]], ['name' => 'Main Walk']),
        walkway([[10.05, -20.02], [10.0501, -20.0201]], ['name' => 'East Path']),
        walkway([[10.051, -20.021], [10.052, -20.022]], ['name' => 'Stair Walk', 'steps' => true]),
        walkway([[10.051, -20.021], [10.0505, -20.0225], [10.052, -20.022]], ['name' => 'Ramp']),
        walkway([[10.052, -20.022], [10.053, -20.023]], ['name' => 'Tower Stairs', 'steps' => true]),
    ];
}

/**
 * Seed the campus and its walkways, and point the add-on at them.
 */
function seedRoutes(): void
{
    seedCampus();
    saveFacility('building-1', 'building', [
        'title' => 'Central Building',
        'map' => ['lat' => 10.0501, 'lng' => -20.0201],
        'entrances' => [
            ['id' => 'main-door', 'label' => 'Main door', 'is_main' => true, 'step_free' => 'no', 'map' => ['lat' => 10.0501, 'lng' => -20.0201]],
            ['id' => 'east-door', 'label' => 'East door', 'is_main' => false, 'step_free' => 'yes', 'map' => ['lat' => 10.05, 'lng' => -20.02], 'arrival_description' => 'The east door opens by itself.'],
        ],
    ]);
    saveFacility('building-5', 'building', [
        'title' => 'Annex',
        'entrances' => [['id' => 'annex-main', 'label' => 'Front door', 'is_main' => true, 'step_free' => 'no', 'map' => ['lat' => 10.0511, 'lng' => -20.0211]]],
    ]);
    saveFacility('poi-tower', 'point_of_interest', ['title' => 'Bell Tower', 'map' => ['lat' => 10.053, 'lng' => -20.023]]);
    config()->set('aether-campus-wayfinding.routing.paths', writePathFile(campusWalkways()));
}

/**
 * Ask the endpoint for a route.
 *
 * @param  TestCase  $test  The test asking.
 * @param  array<array-key, mixed>  $query  The query string.
 * @return TestResponse<JsonResponse> The response.
 */
function requestRoute(TestCase $test, array $query): TestResponse
{
    return $test->getJson('/!/aether-campus-wayfinding/route?'.http_build_query($query));
}

/**
 * The instructions of a route's steps, in order.
 *
 * @param  TestResponse<JsonResponse>  $response  The endpoint's response.
 * @return list<string> The instructions.
 */
function instructions(TestResponse $response): array
{
    $steps = $response->json('route.steps');

    return is_array($steps) ? array_values(array_filter(array_column($steps, 'instruction'), is_string(...))) : [];
}

/**
 * One field of a route's steps, in order.
 *
 * @param  TestResponse<JsonResponse>  $response  The endpoint's response.
 * @param  string  $field  The field, such as `coordinate` or `meters`.
 * @return list<mixed> The values.
 */
function stepField(TestResponse $response, string $field): array
{
    $steps = $response->json('route.steps');

    return is_array($steps) ? array_column(array_filter($steps, is_array(...)), $field) : [];
}
