<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use UAMSWeb\Aether\CampusWayfinding\Tests\Support\TemporaryPaths;
use UAMSWeb\Aether\CampusWayfinding\Tiles\PmTiles;
use UAMSWeb\Aether\CampusWayfinding\Tiles\Varint;

/*
 * The tile builder, run as a site runs it, over fictional campus data
 * (tests/Fixtures/campus-data). tests/Browser/tiles.spec.js reads a built file
 * with the libraries the map uses.
 */

/**
 * A directory of this test's own.
 */
function tileDirectory(): string
{
    $directory = TemporaryPaths::make('aether-tiles');
    File::ensureDirectoryExists($directory);

    return $directory;
}

/**
 * The 8 byte number at a place in a file.
 */
function number(string $file, int $offset): int
{
    $read = unpack('P', $file, $offset);
    $value = $read === false ? null : $read[1];

    return is_int($value) ? $value : 0;
}

/**
 * Run the command.
 *
 * @param  list<string>  $inputs  The inputs.
 * @param  array<string, string>  $options  The options.
 * @return array{0: int, 1: string} The exit code and what it said.
 */
function buildTiles(array $inputs, array $options): array
{
    $code = Artisan::call('aether-campus-wayfinding:build-tiles', ['input' => $inputs, ...$options]);

    return [$code, Artisan::output()];
}

it("builds a PMTiles file from a site's data, a layer to a file", function (): void {
    $fixtures = __DIR__.'/../Fixtures/campus-data';
    $output = tileDirectory().'/campus.pmtiles';

    [$code, $said] = buildTiles([$fixtures.'/buildings.geojson', 'walkways='.$fixtures.'/paths.geojson'], ['--output' => $output, '--min-zoom' => '14', '--max-zoom' => '16']);

    $file = (string) File::get($output);
    // The metadata's offset and length follow the root directory's, as 8 byte numbers from byte 8
    $metadata = json_decode((string) gzdecode(substr($file, number($file, 24), number($file, 32))), true);
    $layers = is_array($metadata) && is_array($metadata['vector_layers'] ?? null) ? array_values($metadata['vector_layers']) : [];

    expect($code)->toBe(0)
        ->and($said)->toContain('tiles to '.$output)
        ->and(substr($file, 0, 8))->toBe("PMTiles\x03")
        ->and(array_column($layers, 'id'))->toBe(['buildings', 'walkways'])
        ->and(array_column($layers, 'fields')[0] ?? null)->toBe(['name' => 'String', 'levels' => 'Number', 'height' => 'Number', 'open' => 'Boolean'])
        ->and(File::glob(dirname($output).'/*.part'))->toBe([]);
});

it('numbers tiles along the Hilbert curve, as the format does', function (): void {
    expect([PmTiles::tileId(0, 0, 0), PmTiles::tileId(1, 0, 0), PmTiles::tileId(1, 0, 1), PmTiles::tileId(1, 1, 1), PmTiles::tileId(1, 1, 0), PmTiles::tileId(2, 0, 0)])
        ->toBe([0, 1, 2, 3, 4, 5]);
});

it('refuses data it cannot draw, and writes nothing', function (string $data, string $says): void {
    $directory = tileDirectory();
    File::put($directory.'/bad.geojson', $data);

    [$code, $said] = buildTiles([$directory.'/bad.geojson'], ['--output' => $directory.'/campus.pmtiles']);

    expect($code)->toBe(1)
        ->and($said)->toContain($says)
        ->and(File::exists($directory.'/campus.pmtiles'))->toBeFalse();
})->with([
    'not JSON' => ['{', 'is not valid JSON'],
    'not a collection' => ['{"type":"Feature"}', 'is not a GeoJSON FeatureCollection'],
    'no features' => ['{"type":"FeatureCollection","features":[]}', 'has no features'],
    'a geometry collection' => ['{"type":"FeatureCollection","features":[{"type":"Feature","geometry":{"type":"GeometryCollection","geometries":[]}}]}', 'is not a Feature with'],
    'a latitude off the map' => ['{"type":"FeatureCollection","features":[{"type":"Feature","geometry":{"type":"Point","coordinates":[0,89]}}]}', 'not a longitude and latitude'],
    'a line across the 180th meridian' => ['{"type":"FeatureCollection","features":[{"type":"Feature","geometry":{"type":"LineString","coordinates":[[179.999,0],[-179.999,0]]}}]}', 'crosses the 180th meridian'],
    'a line of one point' => ['{"type":"FeatureCollection","features":[{"type":"Feature","geometry":{"type":"LineString","coordinates":[[0,0]]}}]}', 'too few points'],
    'a property that is a list' => ['{"type":"FeatureCollection","features":[{"type":"Feature","properties":{"tags":[1]},"geometry":{"type":"Point","coordinates":[0,0]}}]}', 'is a list or an object'],
]);

it('refuses a request it cannot meet', function (array $inputs, array $options, string $says): void {
    /** @var list<string> $inputs */
    /** @var array<string, string> $options */
    $fixtures = __DIR__.'/../Fixtures/campus-data';
    $inputs = str_replace('FIXTURES', $fixtures, $inputs);

    [$code, $said] = buildTiles($inputs, $options + ['--output' => tileDirectory().'/campus.pmtiles']);

    expect($code)->toBe(1)->and($said)->toContain($says);
})->with([
    'a missing file' => [['FIXTURES/none.geojson'], [], 'There is no data file'],
    'one layer named twice' => [['FIXTURES/paths.geojson', 'paths=FIXTURES/buildings.geojson'], [], 'Two inputs make a layer named paths'],
    'no output' => [['FIXTURES/paths.geojson'], ['--output' => ''], 'Name the file to write'],
    'a zoom past the deepest' => [['FIXTURES/paths.geojson'], ['--max-zoom' => '21'], 'Zooms run from 0 to 20'],
    'zooms the wrong way round' => [['FIXTURES/paths.geojson'], ['--min-zoom' => '12', '--max-zoom' => '11'], 'Zooms run from'],
    'a zoom that is not a number' => [['FIXTURES/paths.geojson'], ['--min-zoom' => 'low'], '--min-zoom is a whole number'],
    'a directory that is not there' => [['FIXTURES/paths.geojson'], ['--output' => '/no-such-directory/campus.pmtiles'], 'There is no directory'],
]);

it('writes the largest and smallest whole numbers as they are', function (): void {
    // Zigzag of these sets the top bit, which PHP reads as a negative number
    expect(bin2hex(Varint::encode(-1)))->toBe('ffffffffffffffffff01')
        ->and(bin2hex(Varint::encode(PHP_INT_MIN)))->toBe('80808080808080808001')
        ->and(bin2hex(Varint::encode(300)))->toBe('ac02');
});

it('counts the tiles a long line crosses, not the box around it', function (): void {
    // At zoom 20 this line's box holds several hundred thousand tiles, and the line about a thousand
    $directory = tileDirectory();
    File::put($directory.'/roads.geojson', '{"type":"FeatureCollection","features":[{"type":"Feature","geometry":{"type":"LineString","coordinates":[[-20.2,10.0],[-20.0,10.16]]}}]}');

    [$code, $said] = buildTiles([$directory.'/roads.geojson'], ['--output' => $directory.'/roads.pmtiles', '--min-zoom' => '20', '--max-zoom' => '20']);

    expect($code)->toBe(0)->and($said)->toContain('tiles to');
});

it('refuses an area that would need more tiles than a campus does', function (): void {
    $directory = tileDirectory();
    File::put($directory.'/land.geojson', '{"type":"FeatureCollection","features":[{"type":"Feature","geometry":{"type":"Polygon","coordinates":[[[-21,9],[-19,9],[-19,11],[-21,11],[-21,9]]]}}]}');

    [$code, $said] = buildTiles([$directory.'/land.geojson'], ['--output' => $directory.'/land.pmtiles', '--min-zoom' => '18', '--max-zoom' => '18']);

    expect($code)->toBe(1)->and($said)->toContain('needs more than 100000 tiles');
});
