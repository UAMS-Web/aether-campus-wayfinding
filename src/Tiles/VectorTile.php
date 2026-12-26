<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Tiles;

/**
 * Encodes one tile in the Mapbox Vector Tile format, version 2: features are
 * cut to the tile and a margin around it, and written on a 4096 unit grid.
 */
final class VectorTile
{
    /**
     * The tile's width in its own units.
     */
    public const int EXTENT = 4096;

    /**
     * How far past the tile's edges geometry is kept, so strokes meet across tiles.
     */
    public const int BUFFER = 64;

    /**
     * One layer's bytes for a tile, or an empty string when nothing of the
     * features falls on it.
     *
     * @param  string  $name  The layer's name.
     * @param  list<array{type: int, parts: list<list<list<array{0: float, 1: float}>>>, properties: array<string, bool|int|float|string>}>  $features  The features, projected.
     * @param  int  $zoom  The tile's zoom.
     * @param  int  $x  Its column.
     * @param  int  $y  Its row.
     * @return string The layer as a field of the tile message.
     */
    public static function layer(string $name, array $features, int $zoom, int $x, int $y): string
    {
        $keys = [];
        $values = [];
        $encoded = '';
        foreach ($features as $feature) {
            $geometry = self::geometry($feature['type'], self::place($feature['parts'], $zoom, $x, $y));
            if ($geometry === []) {
                continue;
            }

            // Refer to each key and value by its place in the layer's lists
            $tags = [];
            foreach ($feature['properties'] as $key => $value) {
                $tags[] = $keys[$key] ??= count($keys);
                $tags[] = $values[self::value($value)] ??= count($values);
            }
            $body = ($tags === [] ? '' : self::bytes(2, self::packed($tags))).self::field(3, $feature['type']).self::bytes(4, self::packed($geometry));
            $encoded .= self::bytes(2, $body);
        }
        if ($encoded === '') {
            return '';
        }

        $layer = self::field(15, 2).self::bytes(1, $name).$encoded;
        foreach (array_keys($keys) as $key) {
            $layer .= self::bytes(3, (string) $key);
        }
        foreach (array_keys($values) as $value) {
            $layer .= self::bytes(4, $value);
        }

        return self::bytes(3, $layer.self::field(5, self::EXTENT));
    }

    /**
     * Move projected points into the tile's units.
     *
     * @param  list<list<list<array{0: float, 1: float}>>>  $parts  The parts.
     * @return list<list<list<array{0: float, 1: float}>>> The parts, in tile units.
     */
    private static function place(array $parts, int $zoom, int $x, int $y): array
    {
        $scale = 1 << $zoom;
        $move = static fn (array $point): array => [($point[0] * $scale - $x) * self::EXTENT, ($point[1] * $scale - $y) * self::EXTENT];

        return array_map(static fn (array $rings): array => array_map(static fn (array $ring): array => array_map($move, $ring), $rings), $parts);
    }

    /**
     * A feature's drawing commands, empty when none of it is on the tile.
     *
     * @param  int  $type  1 point, 2 line, 3 polygon.
     * @param  list<list<list<array{0: float, 1: float}>>>  $parts  The parts, in tile units.
     * @return list<int> The command and parameter integers.
     */
    private static function geometry(int $type, array $parts): array
    {
        $paths = [];
        foreach ($parts as $rings) {
            if ($type === 1) {
                foreach ($rings[0] as $point) {
                    if (self::inside($point)) {
                        $paths[] = [self::round($point)];
                    }
                }
            } elseif ($type === 2) {
                foreach (self::clipLine($rings[0]) as $piece) {
                    $piece = self::snap($piece);
                    if (count($piece) > 1) {
                        $paths[] = $piece;
                    }
                }
            } else {
                foreach ($rings as $index => $ring) {
                    $ring = self::ring($ring, $index === 0);
                    // Without its outer ring, a polygon's holes have nothing to cut
                    if ($ring === null && $index === 0) {
                        break;
                    }
                    if ($ring !== null) {
                        $paths[] = $ring;
                    }
                }
            }
        }

        return $paths === [] ? [] : self::commands($type, $paths);
    }

    /**
     * Write paths as move, line and close commands, each point relative to the
     * one before it.
     *
     * @param  int  $type  1 point, 2 line, 3 polygon.
     * @param  non-empty-list<non-empty-list<array{0: int, 1: int}>>  $paths  The paths.
     * @return list<int> The integers.
     */
    private static function commands(int $type, array $paths): array
    {
        $cursor = [0, 0];
        $out = [];
        $step = static function (array $point) use (&$cursor, &$out): void {
            foreach ([0, 1] as $axis) {
                $delta = $point[$axis] - $cursor[$axis];
                $out[] = ($delta << 1) ^ ($delta >> 63);
            }
            $cursor = $point;
        };

        // All points of a point feature share one move command
        if ($type === 1) {
            $out[] = 1 | (count($paths) << 3);
            foreach ($paths as $path) {
                $step($path[0]);
            }

            return $out;
        }

        foreach ($paths as $path) {
            $out[] = 1 | (1 << 3);
            $step($path[0]);
            $out[] = 2 | ((count($path) - 1) << 3);
            foreach (array_slice($path, 1) as $point) {
                $step($point);
            }
            if ($type === 3) {
                $out[] = 7 | (1 << 3);
            }
        }

        return $out;
    }

    /**
     * A polygon ring cut to the tile, wound as the format asks (an outer ring
     * with positive area, a hole with negative), without its closing point.
     *
     * @param  list<array{0: float, 1: float}>  $ring  The ring.
     * @return non-empty-list<array{0: int, 1: int}>|null The ring, or null when nothing of its area is on the tile.
     */
    private static function ring(array $ring, bool $outer): ?array
    {
        // Cut against each edge of the margin in turn
        foreach ([[0, -self::BUFFER, 1], [0, self::EXTENT + self::BUFFER, -1], [1, -self::BUFFER, 1], [1, self::EXTENT + self::BUFFER, -1]] as [$axis, $edge, $side]) {
            $cut = [];
            if ($ring === []) {
                return null;
            }
            $previous = $ring[count($ring) - 1];
            foreach ($ring as $point) {
                $in = ($point[$axis] - $edge) * $side >= 0;
                if ($in !== (($previous[$axis] - $edge) * $side >= 0)) {
                    $t = ($edge - $previous[$axis]) / ($point[$axis] - $previous[$axis]);
                    $cut[] = [$previous[0] + ($point[0] - $previous[0]) * $t, $previous[1] + ($point[1] - $previous[1]) * $t];
                }
                if ($in) {
                    $cut[] = $point;
                }
                $previous = $point;
            }
            $ring = $cut;
        }

        $ring = self::snap($ring);
        if (count($ring) > 1 && $ring[0] === $ring[count($ring) - 1]) {
            array_pop($ring);
        }
        if (count($ring) < 3) {
            return null;
        }

        $area = 0;
        foreach ($ring as $i => $point) {
            $next = $ring[($i + 1) % count($ring)];
            $area += $point[0] * $next[1] - $next[0] * $point[1];
        }
        if ($area === 0) {
            return null;
        }

        return ($area > 0) === $outer ? $ring : array_reverse($ring);
    }

    /**
     * A line cut to the tile, as the pieces that lie on it.
     *
     * @param  list<array{0: float, 1: float}>  $line  The line.
     * @return list<list<array{0: float, 1: float}>> The pieces.
     */
    private static function clipLine(array $line): array
    {
        $low = -self::BUFFER;
        $high = self::EXTENT + self::BUFFER;
        $pieces = [];
        $piece = [];
        for ($i = 1; $i < count($line); $i++) {
            [$from, $to] = [$line[$i - 1], $line[$i]];

            // Narrow the segment's share of itself, from 0 to 1, to what is inside every edge
            [$start, $end] = [0.0, 1.0];
            foreach ([0, 1] as $axis) {
                $delta = $to[$axis] - $from[$axis];
                foreach ([[-$delta, $from[$axis] - $low], [$delta, $high - $from[$axis]]] as [$p, $q]) {
                    if ($p == 0) {
                        $end = $q < 0 ? -1.0 : $end;
                    } elseif ($p < 0) {
                        $start = max($start, $q / $p);
                    } else {
                        $end = min($end, $q / $p);
                    }
                }
            }
            if ($start > $end) {
                continue;
            }
            $at = static fn (float $t): array => [$from[0] + ($to[0] - $from[0]) * $t, $from[1] + ($to[1] - $from[1]) * $t];

            // A segment entering from outside starts a piece, and one leaving ends it
            if ($piece === [] || $start > 0.0) {
                if (count($piece) > 1) {
                    $pieces[] = $piece;
                }
                $piece = [$at($start)];
            }
            $piece[] = $at($end);
            if ($end < 1.0) {
                $pieces[] = $piece;
                $piece = [];
            }
        }
        if (count($piece) > 1) {
            $pieces[] = $piece;
        }

        return $pieces;
    }

    /**
     * Put points on the tile's grid, leaving out any that fall on the one before.
     *
     * @param  list<array{0: float, 1: float}>  $points  The points.
     * @return list<array{0: int, 1: int}> The grid points.
     */
    private static function snap(array $points): array
    {
        $snapped = [];
        foreach ($points as $point) {
            $point = self::round($point);
            if ($snapped === [] || $snapped[count($snapped) - 1] !== $point) {
                $snapped[] = $point;
            }
        }

        return $snapped;
    }

    /**
     * @param  array{0: float, 1: float}  $point
     * @return array{0: int, 1: int}
     */
    private static function round(array $point): array
    {
        return [(int) round($point[0]), (int) round($point[1])];
    }

    /**
     * @param  array{0: float, 1: float}  $point
     */
    private static function inside(array $point): bool
    {
        return min($point) >= -self::BUFFER && max($point) <= self::EXTENT + self::BUFFER;
    }

    /**
     * A property value as the format's Value message.
     */
    private static function value(bool|int|float|string $value): string
    {
        return match (true) {
            is_bool($value) => self::field(7, (int) $value),
            is_int($value) => self::field(6, ($value << 1) ^ ($value >> 63)),
            is_float($value) => chr((3 << 3) | 1).pack('e', $value),
            default => self::bytes(1, $value),
        };
    }

    /**
     * A number field.
     */
    private static function field(int $number, int $value): string
    {
        return Varint::encode($number << 3).Varint::encode($value);
    }

    /**
     * A length-delimited field.
     */
    private static function bytes(int $number, string $value): string
    {
        return Varint::encode(($number << 3) | 2).Varint::encode(strlen($value)).$value;
    }

    /**
     * Packed numbers.
     *
     * @param  list<int>  $numbers
     */
    private static function packed(array $numbers): string
    {
        return implode('', array_map(Varint::encode(...), $numbers));
    }
}
