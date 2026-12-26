<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Tiles;

/**
 * The variable-length integers both the tile format and the file format use.
 */
final class Varint
{
    /**
     * A number read as unsigned, seven bits to a byte, lowest first. A
     * negative integer is the unsigned one with its bits, as zigzag encoding
     * of a very large value makes.
     */
    public static function encode(int $value): string
    {
        $out = '';
        while (($value & ~0x7F) !== 0) {
            $out .= chr(($value & 0x7F) | 0x80);
            // Shift in zeros, not the sign
            $value = ($value >> 7) & (PHP_INT_MAX >> 6);
        }

        return $out.chr($value);
    }
}
