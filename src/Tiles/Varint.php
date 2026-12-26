<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Tiles;

/**
 * The variable-length integers both the tile format and the file format use.
 */
final class Varint
{
    /**
     * A number that is zero or more, seven bits to a byte, lowest first.
     */
    public static function encode(int $value): string
    {
        $out = '';
        while ($value > 0x7F) {
            $out .= chr(($value & 0x7F) | 0x80);
            $value >>= 7;
        }

        return $out.chr($value);
    }
}
