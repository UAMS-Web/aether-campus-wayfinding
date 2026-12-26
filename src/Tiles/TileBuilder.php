<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Tiles;

/**
 * Builds a PMTiles file of vector tiles from a site's campus data: one GeoJSON
 * file to a layer. It reads nothing else and publishes nothing; the site puts
 * the file where its map style points.
 */
final class TileBuilder
{
    /**
     * The zoom levels built when none are given. MapLibre stretches the last
     * one for closer views.
     */
    public const int MIN_ZOOM = 10;

    public const int MAX_ZOOM = 16;

    /**
     * The deepest zoom that can be asked for.
     */
    public const int DEEPEST_ZOOM = 20;

    /**
     * The most tiles one layer's features may reach, so data far larger than a
     * campus is refused and not built for hours.
     */
    public const int MAX_TILES = 100_000;

    /**
     * Build the file.
     *
     * @param  array<string, string>  $inputs  Each layer's GeoJSON file, by the layer's name.
     * @param  string  $output  Where to write the file.
     * @param  int  $minZoom  The lowest zoom.
     * @param  int  $maxZoom  The highest zoom.
     * @return int The number of tiles written.
     *
     * @throws InvalidCampusData When the data or the request cannot be built from.
     */
    public function build(array $inputs, string $output, int $minZoom = self::MIN_ZOOM, int $maxZoom = self::MAX_ZOOM): int
    {
        if ($inputs === []) {
            throw new InvalidCampusData('Give at least one GeoJSON file of campus data.');
        }
        if ($minZoom < 0 || $maxZoom > self::DEEPEST_ZOOM || $minZoom > $maxZoom) {
            throw new InvalidCampusData('Zooms run from 0 to '.self::DEEPEST_ZOOM.', the lowest first.');
        }

        // Read every layer before building, so a bad file leaves no half-built output
        $layers = [];
        foreach ($inputs as $name => $path) {
            $layers[] = CampusLayer::fromFile((string) $name, $path);
        }

        $tiles = [];
        foreach (range($minZoom, $maxZoom) as $zoom) {
            foreach ($layers as $layer) {
                foreach ($this->reached($layer, $zoom) as [$x, $y, $features]) {
                    $bytes = VectorTile::layer($layer->name, $features, $zoom, $x, $y);
                    if ($bytes === '') {
                        continue;
                    }
                    $id = PmTiles::tileId($zoom, $x, $y);
                    $tiles[$id] = ($tiles[$id] ?? '').$bytes;
                    if (count($tiles) > self::MAX_TILES) {
                        throw new InvalidCampusData('The data needs more than '.self::MAX_TILES.' tiles. Build a lower highest zoom, or less ground.');
                    }
                }
            }
        }
        if ($tiles === []) {
            throw new InvalidCampusData('No feature of the data draws anything at these zooms.');
        }

        $this->put($output, PmTiles::write(array_map(PmTiles::gzip(...), $tiles), self::metadata($layers, $minZoom, $maxZoom), self::bounds($layers), $minZoom, $maxZoom));

        return count($tiles);
    }

    /**
     * The tiles a layer's features may fall on at a zoom, each with those features.
     *
     * @return list<array{0: int, 1: int, 2: list<array{type: int, parts: list<list<list<array{0: float, 1: float}>>>, properties: array<string, bool|int|float|string>}>}> The column, row and features of each tile.
     *
     * @throws InvalidCampusData When there are too many.
     */
    private function reached(CampusLayer $layer, int $zoom): array
    {
        $scale = 1 << $zoom;
        $tiles = [];
        foreach ($layer->features as $feature) {
            foreach (self::keys($feature, $scale) as $key => [$x, $y]) {
                $tiles[$key] ??= [$x, $y, []];
                $tiles[$key][2][] = $feature;
            }
            if (count($tiles) > self::MAX_TILES) {
                throw new InvalidCampusData('The data needs more than '.self::MAX_TILES.' tiles. Build a lower highest zoom, or less ground.');
            }
        }

        return array_values($tiles);
    }

    /**
     * The tiles one feature may fall on: those near each point, those along
     * each stretch of a line, and all those in the box of an area.
     *
     * @param  array{type: int, parts: list<list<list<array{0: float, 1: float}>>>, properties: array<string, bool|int|float|string>}  $feature  The feature.
     * @param  int  $scale  The zoom's width in tiles.
     * @return array<string, array{0: int, 1: int}> The column and row of each tile, by both.
     *
     * @throws InvalidCampusData When there are too many.
     */
    private static function keys(array $feature, int $scale): array
    {
        $keys = [];
        foreach ($feature['parts'] as $rings) {
            foreach ($rings as $ring) {
                if ($feature['type'] === 3) {
                    self::box($keys, $ring, $scale);

                    continue;
                }

                // Cut each stretch of a line into pieces no longer than a tile, and take each piece's box
                $previous = null;
                foreach ($ring as $point) {
                    if ($feature['type'] === 1 || $previous === null) {
                        self::box($keys, [$point], $scale);
                        $previous = $point;

                        continue;
                    }
                    $steps = max(1, (int) ceil(max(abs($point[0] - $previous[0]), abs($point[1] - $previous[1])) * $scale));
                    if ($steps > self::MAX_TILES) {
                        throw new InvalidCampusData('The data needs more than '.self::MAX_TILES.' tiles. Build a lower highest zoom, or less ground.');
                    }
                    $from = $previous;
                    for ($i = 1; $i <= $steps; $i++) {
                        $to = [$previous[0] + ($point[0] - $previous[0]) * $i / $steps, $previous[1] + ($point[1] - $previous[1]) * $i / $steps];
                        self::box($keys, [$from, $to], $scale);
                        $from = $to;
                    }
                    $previous = $point;
                }
            }
        }

        return $keys;
    }

    /**
     * Add the tiles in the box of some points, widened by the margin.
     *
     * @param  array<string, array{0: int, 1: int}>  $keys  The tiles so far.
     * @param  list<array{0: float, 1: float}>  $points  The points.
     * @param  int  $scale  The zoom's width in tiles.
     *
     * @throws InvalidCampusData When the box holds too many.
     */
    private static function box(array &$keys, array $points, int $scale): void
    {
        if ($points === []) {
            return;
        }
        $margin = VectorTile::BUFFER / VectorTile::EXTENT;
        $xs = array_column($points, 0);
        $ys = array_column($points, 1);
        $left = max(0, (int) floor(min($xs) * $scale - $margin));
        $right = min($scale - 1, (int) floor(max($xs) * $scale + $margin));
        $top = max(0, (int) floor(min($ys) * $scale - $margin));
        $bottom = min($scale - 1, (int) floor(max($ys) * $scale + $margin));
        if (($right - $left + 1) * ($bottom - $top + 1) > self::MAX_TILES) {
            throw new InvalidCampusData('The data needs more than '.self::MAX_TILES.' tiles. Build a lower highest zoom, or less ground.');
        }
        for ($x = $left; $x <= $right; $x++) {
            for ($y = $top; $y <= $bottom; $y++) {
                $keys["{$x}/{$y}"] = [$x, $y];
            }
        }
    }

    /**
     * The metadata a reader lists the layers from.
     *
     * @param  non-empty-list<CampusLayer>  $layers  The layers.
     * @return array<string, mixed> The metadata.
     */
    private static function metadata(array $layers, int $minZoom, int $maxZoom): array
    {
        $described = [];
        foreach ($layers as $layer) {
            $fields = [];
            foreach ($layer->features as $feature) {
                foreach ($feature['properties'] as $key => $value) {
                    $fields[$key] = is_bool($value) ? 'Boolean' : (is_string($value) ? 'String' : 'Number');
                }
            }
            $described[] = ['id' => $layer->name, 'minzoom' => $minZoom, 'maxzoom' => $maxZoom, 'fields' => (object) $fields];
        }

        return ['vector_layers' => $described];
    }

    /**
     * The extent of every layer together.
     *
     * @param  non-empty-list<CampusLayer>  $layers  The layers.
     * @return array{west: float, south: float, east: float, north: float} The extent.
     */
    private static function bounds(array $layers): array
    {
        $all = array_column($layers, 'bounds');

        return [
            'west' => min(array_column($all, 'west')),
            'south' => min(array_column($all, 'south')),
            'east' => max(array_column($all, 'east')),
            'north' => max(array_column($all, 'north')),
        ];
    }

    /**
     * Write the file whole: to a name beside it first, then moved into place,
     * so a map never reads half a file.
     *
     * @throws InvalidCampusData When it cannot be written.
     */
    private function put(string $output, string $bytes): void
    {
        $directory = dirname($output);
        if (! is_dir($directory)) {
            throw new InvalidCampusData("There is no directory {$directory} to write into.");
        }
        $temporary = $output.'.'.bin2hex(random_bytes(6)).'.part';
        if (@file_put_contents($temporary, $bytes) !== strlen($bytes) || ! @rename($temporary, $output)) {
            @unlink($temporary);

            throw new InvalidCampusData("{$output} could not be written.");
        }
    }
}
