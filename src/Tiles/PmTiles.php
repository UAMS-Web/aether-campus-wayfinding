<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Tiles;

/**
 * Writes a PMTiles file, version 3: a fixed header, a root directory, the
 * metadata, any leaf directories, then the tiles in the order of their ids.
 * A reader asks for the parts it needs with range requests.
 */
final class PmTiles
{
    /**
     * The header's size in bytes.
     */
    private const int HEADER = 127;

    /**
     * A reader's first request: the header and the root directory must fit in it.
     */
    private const int FIRST_READ = 16384;

    /**
     * A tile's id: the tiles of every lower zoom, then its place on its own
     * zoom's Hilbert curve.
     */
    public static function tileId(int $zoom, int $x, int $y): int
    {
        $id = 0;
        for ($z = 0; $z < $zoom; $z++) {
            $id += 1 << (2 * $z);
        }
        for ($size = 1 << $zoom, $s = $size >> 1; $s > 0; $s >>= 1) {
            $rx = ($x & $s) > 0 ? 1 : 0;
            $ry = ($y & $s) > 0 ? 1 : 0;
            $id += $s * $s * ((3 * $rx) ^ $ry);

            // Turn the quadrant so the curve carries on through it
            if ($ry === 0) {
                if ($rx === 1) {
                    [$x, $y] = [$size - 1 - $x, $size - 1 - $y];
                }
                [$x, $y] = [$y, $x];
            }
        }

        return $id;
    }

    /**
     * The file's bytes.
     *
     * @param  non-empty-array<int, string>  $tiles  Each tile's gzipped bytes, by tile id.
     * @param  array<string, mixed>  $metadata  The metadata, stored as JSON.
     * @param  array{west: float, south: float, east: float, north: float}  $bounds  The data's extent in degrees.
     * @param  int  $minZoom  The lowest zoom with tiles.
     * @param  int  $maxZoom  The highest.
     */
    public static function write(array $tiles, array $metadata, array $bounds, int $minZoom, int $maxZoom): string
    {
        // Lay the tiles out in id order, and list where each one is
        ksort($tiles);
        $entries = [];
        $offset = 0;
        foreach ($tiles as $id => $bytes) {
            $entries[] = [$id, 1, strlen($bytes), $offset];
            $offset += strlen($bytes);
        }

        [$root, $leaves] = self::directories($entries);
        $json = self::gzip(json_encode($metadata, JSON_THROW_ON_ERROR));

        $at = self::HEADER;
        $header = 'PMTiles'.chr(3);
        foreach ([$root, $json, $leaves] as $section) {
            $header .= pack('PP', $at, strlen($section));
            $at += strlen($section);
        }
        $header .= pack('PP', $at, $offset).pack('PPP', count($tiles), count($entries), count($tiles));
        // Clustered, gzip for the directories and the tiles, vector tiles, then the zooms
        $header .= pack('C6', 1, 2, 2, 1, $minZoom, $maxZoom);
        $degrees = static fn (float $value): string => pack('V', (int) round($value * 10_000_000));
        $header .= $degrees($bounds['west']).$degrees($bounds['south']).$degrees($bounds['east']).$degrees($bounds['north']);
        $header .= pack('C', $minZoom).$degrees(($bounds['west'] + $bounds['east']) / 2).$degrees(($bounds['south'] + $bounds['north']) / 2);

        return $header.$root.$json.$leaves.implode('', $tiles);
    }

    /**
     * The root directory, and the leaf directories when the entries do not fit
     * in the root.
     *
     * @param  non-empty-list<array{0: int, 1: int, 2: int, 3: int}>  $entries  Each entry's tile id, run length, length and offset.
     * @return array{0: string, 1: string} The root and the leaves.
     */
    private static function directories(array $entries): array
    {
        $root = self::directory($entries);
        for ($size = 4096; strlen($root) > self::FIRST_READ - self::HEADER; $size *= 2) {
            $leaves = '';
            $pointers = [];
            foreach (array_chunk($entries, $size) as $chunk) {
                $leaf = self::directory($chunk);
                // A run length of 0 marks a leaf directory
                $pointers[] = [$chunk[0][0], 0, strlen($leaf), strlen($leaves)];
                $leaves .= $leaf;
            }
            $root = self::directory($pointers);
        }

        return [$root, $leaves ?? ''];
    }

    /**
     * One directory, gzipped: the count, then a column each of id steps, run
     * lengths, lengths and offsets.
     *
     * @param  list<array{0: int, 1: int, 2: int, 3: int}>  $entries  The entries, by id.
     */
    private static function directory(array $entries): string
    {
        $ids = '';
        $runs = '';
        $lengths = '';
        $offsets = '';
        $previous = null;
        foreach ($entries as [$id, $run, $length, $offset]) {
            $ids .= Varint::encode($id - ($previous[0] ?? 0));
            $runs .= Varint::encode($run);
            $lengths .= Varint::encode($length);
            // 0 says the tile follows the one before; otherwise the offset plus 1
            $offsets .= Varint::encode($previous !== null && $offset === $previous[1] ? 0 : $offset + 1);
            $previous = [$id, $offset + $length];
        }

        return self::gzip(Varint::encode(count($entries)).$ids.$runs.$lengths.$offsets);
    }

    /**
     * Gzip bytes.
     */
    public static function gzip(string $bytes): string
    {
        return (string) gzencode($bytes, 9);
    }
}
