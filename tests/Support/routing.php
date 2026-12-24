<?php

declare(strict_types=1);

/*
 * Walkway files for the routing tests. Each file is written to its own name in
 * the system's temporary directory, so parallel workers never share one.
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
 * Write a path file, returning its path.
 *
 * @param  mixed  $contents  The file's contents: a list of features for a FeatureCollection, or a string to write as it is.
 * @return string The file's path.
 */
function writePathFile(mixed $contents): string
{
    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'aether-campus-wayfinding-paths-'.uniqid('', true).'.geojson';
    $json = is_string($contents) ? $contents : json_encode(['type' => 'FeatureCollection', 'features' => $contents], JSON_THROW_ON_ERROR);
    file_put_contents($path, $json);

    return $path;
}
